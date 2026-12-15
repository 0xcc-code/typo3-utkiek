<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Service;

use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Package\PackageManager;
use Utkiek\Utkiek\Domain\ConnectionRepository;
use Utkiek\Utkiek\Domain\SiteState;

/**
 * Scan after changes. New cookies, trackers and external fonts usually
 * arrive with an extension or an update. TYPO3 has no event that fires for
 * updates and for Composer, so this class remembers a fingerprint of the
 * TYPO3 version and the active packages with their versions. When it changes
 * between two looks (backend module, dashboard widget, utkiek:refresh), it
 * asks Utkiek for a scan, at most once per MIN_INTERVAL. Whether the scan
 * starts is decided by Utkiek.
 */
class ChangeDetector
{
    public const MIN_INTERVAL = 6 * 3600;
    private const OWN_PACKAGE = 'utkiek';

    public function __construct(
        private readonly PackageManager $packageManager,
        private readonly Typo3Version $typo3Version,
        private readonly ConnectionRepository $connections,
        private readonly StatusService $statusService,
    ) {}

    /**
     * Fingerprint of what is installed right now.
     */
    public function fingerprint(): string
    {
        $packages = [];
        foreach ($this->packageManager->getActivePackages() as $package) {
            $key = $package->getPackageKey();
            if ($key !== self::OWN_PACKAGE) {
                $packages[$key] = (string)$package->getPackageMetaData()->getVersion();
            }
        }
        return self::hash($this->typo3Version->getVersion(), $packages);
    }

    /**
     * @param array<string, string> $packages Package key => version
     */
    public static function hash(string $typo3Version, array $packages): string
    {
        ksort($packages);
        $lines = ['typo3=' . $typo3Version];
        foreach ($packages as $key => $version) {
            $lines[] = $key . '=' . $version;
        }
        return hash('sha256', implode("\n", $lines));
    }

    /**
     * Looks for a change and asks Utkiek for a scan if there was one.
     *
     * @return string Result of the request, empty if none was sent
     */
    public function check(SiteState $site, ?string $fingerprint = null, ?int $now = null): string
    {
        $connection = $site->connection;
        if (!$site->isConnected() || !$connection->autoscanEnabled) {
            return '';
        }
        $fingerprint ??= $this->fingerprint();
        $now ??= time();
        if ($connection->autoscanFingerprint === '') {
            // First look: remember, nothing to compare with.
            $connection->autoscanFingerprint = $fingerprint;
            $this->connections->save($connection);
            return '';
        }
        if ($connection->autoscanFingerprint !== $fingerprint) {
            $connection->autoscanFingerprint = $fingerprint;
            $connection->autoscanPending = true;
            $this->connections->save($connection);
        }
        if (!$connection->autoscanPending || $now < self::plannedAt($site, $now)) {
            return '';
        }
        $result = $this->statusService->rescan($site, true);
        $connection->autoscanPending = false;
        $connection->autoscanLastTime = $now;
        $connection->autoscanLastResult = $result;
        $this->connections->save($connection);
        return $result;
    }

    /**
     * Earliest time of the next request, 0 if no change is waiting.
     */
    public static function plannedAt(SiteState $site, int $now): int
    {
        $connection = $site->connection;
        if (!$connection->autoscanPending || !$connection->autoscanEnabled) {
            return 0;
        }
        return $connection->autoscanLastTime > 0 ? max($now, $connection->autoscanLastTime + self::MIN_INTERVAL) : $now;
    }

    /**
     * Switches scans after changes on or off.
     */
    public function setEnabled(SiteState $site, bool $enabled): void
    {
        $connection = $site->connection;
        $connection->autoscanEnabled = $enabled;
        $connection->autoscanPending = false;
        // Changes made while it was switched off do not count.
        $connection->autoscanFingerprint = $enabled ? $this->fingerprint() : '';
        $this->connections->save($connection);
    }
}
