<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Service;

use TYPO3\CMS\Core\Cache\CacheManager;
use Utkiek\Utkiek\Api\Client;
use Utkiek\Utkiek\Api\Response;
use Utkiek\Utkiek\Domain\Connection;
use Utkiek\Utkiek\Domain\ConnectionRepository;
use Utkiek\Utkiek\Domain\SiteState;
use Utkiek\Utkiek\Settings;
use Utkiek\Utkiek\Version;

/**
 * Keeps the last answer of GET /site/v1/status in the database, so that the
 * backend shows a result even when Utkiek cannot be reached. The backend
 * module and the dashboard widget refresh it once it is older than an hour,
 * the console command utkiek:refresh on every run. Every successful refresh
 * also updates the proof of authorization, the findings and the image of
 * the badge.
 */
class StatusService
{
    public const MAX_AGE = 3600;
    public const MAX_AGE_SCAN = 120;
    public const FINDINGS_MAX_AGE = 86400;

    public const ERROR_INVALID_KEY = 'invalid_key';
    public const ERROR_SITE_MISMATCH = 'site_mismatch';
    public const ERROR_UNREACHABLE = 'unreachable';
    public const ERROR_FAILED = 'failed';
    public const ERROR_UPGRADE = 'upgrade_required';

    public const UPDATE_REQUIRED = 'required';
    public const UPDATE_RECOMMENDED = 'recommended';

    public const SCAN_STARTED = 'started';

    public function __construct(
        private readonly Client $client,
        private readonly ConnectionRepository $connections,
        private readonly BadgeService $badgeService,
        private readonly Settings $settings,
        private readonly CacheManager $cacheManager,
    ) {}

    /**
     * Fetches the status and stores it. On errors the last status stays.
     *
     * @return string Empty on success, otherwise one of the ERROR_ constants
     */
    public function refresh(SiteState $site): string
    {
        if (!$site->isConnected()) {
            return '';
        }
        $error = $this->fetch($site, $site->key());
        $this->connections->save($site->connection);
        return $error;
    }

    /**
     * Refreshes if the stored status is older than an hour (two minutes
     * while a scan runs) or was fetched by another version of the extension.
     */
    public function refreshIfStale(SiteState $site): void
    {
        if (!$site->isConnected()) {
            return;
        }
        $connection = $site->connection;
        $maxAge = $connection->value('result', 'scan_running') === true ? self::MAX_AGE_SCAN : self::MAX_AGE;
        if (time() - $connection->statusCheckedAt < $maxAge && $connection->statusVersion === Version::VERSION) {
            return;
        }
        $this->refresh($site);
    }

    /**
     * Saves the key if Utkiek accepts it, then asks Utkiek to check the proof.
     *
     * @return string connected, connected_pending, key_format or an error
     */
    public function connect(SiteState $site, string $key): string
    {
        if (!Client::isValidKey($key)) {
            return 'key_format';
        }
        $connection = $site->connection;
        $before = clone $connection;
        $error = $this->fetch($site, $key);
        if ($error !== '') {
            // Nothing is stored for a key Utkiek did not accept.
            $site->connection = $before;
            return $error;
        }
        if (!$site->keyIsFromEnvironment()) {
            $connection->siteKey = $key;
        }
        $connection->siteUrl = $site->url;
        $this->connections->save($connection);
        $this->flushStartPage($site);

        $verified = $connection->value('verification', 'status') === 'verified'
            && in_array($connection->value('verification', 'method'), ['meta', 'file', 'dns'], true);
        if (!$verified) {
            $verified = $this->verify($site) === 'verified';
        }
        return $verified ? 'connected' : 'connected_pending';
    }

    /**
     * Revokes the key at Utkiek and removes everything stored here,
     * including the proof.
     */
    public function disconnect(SiteState $site): void
    {
        if ($site->isConnected()) {
            $this->client->request('DELETE', '/site/v1/connection', $site->key(), $site->url);
        }
        $hadBadge = $site->connection->badgeSvg !== '';
        $this->connections->delete($site->identifier);
        $site->connection = new Connection($site->identifier);
        $this->flushStartPage($site);
        if ($hadBadge) {
            $this->flushBadge();
        }
    }

    /**
     * Asks Utkiek to look for the proof on this website.
     *
     * @return string verified, missing, limit or an error
     */
    public function verify(SiteState $site): string
    {
        $response = $this->client->request('POST', '/site/v1/verify', $site->key(), $site->url, Client::TIMEOUT_VERIFY);
        if ($response->isUnreachable()) {
            return self::ERROR_UNREACHABLE;
        }
        if ($response->code === 429) {
            return 'limit';
        }
        if ($response->code !== 200) {
            return self::ERROR_FAILED;
        }
        $this->refresh($site);
        foreach (is_array($response->body['checks'] ?? null) ? $response->body['checks'] : [] as $check) {
            if (is_array($check) && ($check['status'] ?? '') === 'ok') {
                return 'verified';
            }
        }
        return 'missing';
    }

    /**
     * Asks Utkiek for a scan. Whether it starts is decided by Utkiek (plan,
     * waiting time, proof).
     *
     * @param bool $afterChange True for a scan after a change to the website
     * @return string started, running, wait, unverified, email, plan,
     *                inactive, invalid_key, unreachable or failed
     */
    public function rescan(SiteState $site, bool $afterChange = false): string
    {
        $response = $this->client->request('POST', '/site/v1/rescan' . ($afterChange ? '?trigger=change' : ''), $site->key(), $site->url);
        $result = self::scanResult($response);
        if ($result === self::SCAN_STARTED) {
            $connection = $site->connection;
            if ($connection->statusData !== null) {
                $stored = $connection->result();
                $stored['scan_running'] = true;
                $connection->statusData['result'] = $stored;
                $connection->statusCheckedAt = time();
                $this->connections->save($connection);
            }
        } elseif ($result === self::ERROR_INVALID_KEY || ($result === 'wait' && !$afterChange)) {
            $this->refresh($site);
        }
        return $result;
    }

    /**
     * Short code for the answer of Utkiek to a request for a scan.
     */
    public static function scanResult(Response $response): string
    {
        if ($response->isUnreachable()) {
            return self::ERROR_UNREACHABLE;
        }
        if ($response->code === 202) {
            return self::SCAN_STARTED;
        }
        if ($response->code === 401) {
            return self::ERROR_INVALID_KEY;
        }
        $byReason = [
            'plan_required' => 'plan',
            'scan_pending' => 'running',
            'verification_required' => 'unverified',
            'email_not_verified' => 'email',
        ];
        if (isset($byReason[$response->reason])) {
            return $byReason[$response->reason];
        }
        if ($response->code === 429) {
            return 'wait';
        }
        if ($response->code === 403) {
            return 'inactive';
        }
        return self::ERROR_FAILED;
    }

    /**
     * Whether Utkiek asks for a newer version of this extension. Compares
     * the versions Utkiek named with the running version, because the stored
     * status can be older than an update of the extension.
     *
     * @return string UPDATE_REQUIRED, UPDATE_RECOMMENDED or an empty string
     */
    public static function updateLevel(Connection $connection, string $running = Version::VERSION): string
    {
        if ($connection->statusError === self::ERROR_UPGRADE) {
            return $connection->statusVersion === $running ? self::UPDATE_REQUIRED : '';
        }
        $levels = [
            'min_version' => self::UPDATE_REQUIRED,
            'recommended_version' => self::UPDATE_RECOMMENDED,
        ];
        foreach ($levels as $field => $level) {
            $version = $connection->value('plugin', $field);
            if (Sanitizer::isVersion($version) && version_compare($running, $version, '<')) {
                return $level;
            }
        }
        return '';
    }

    /**
     * Sorts an answer of GET /site/v1/status into the error states.
     */
    public static function statusError(Response $response): string
    {
        if ($response->isUnreachable()) {
            return self::ERROR_UNREACHABLE;
        }
        if ($response->code === 200 && isset($response->body['site'], $response->body['verification'])) {
            return '';
        }
        if ($response->code === 401) {
            return self::ERROR_INVALID_KEY;
        }
        if ($response->code === 409 && $response->reason === self::ERROR_SITE_MISMATCH) {
            return self::ERROR_SITE_MISMATCH;
        }
        if ($response->code === 410) {
            return self::ERROR_UPGRADE;
        }
        return self::ERROR_FAILED;
    }

    /**
     * Fetches the status with the given key into the connection, without
     * saving it.
     */
    private function fetch(SiteState $site, string $key): string
    {
        $connection = $site->connection;
        $now = time();
        $response = $this->client->request('GET', '/site/v1/status', $key, $site->url);
        $connection->statusCheckedAt = $now;
        $connection->statusVersion = Version::VERSION;
        $connection->statusError = self::statusError($response);
        if ($connection->statusError !== '') {
            return $connection->statusError;
        }
        $data = Sanitizer::tree($response->body);
        $connection->statusData = is_array($data) ? $data : [];
        $connection->statusFetchedAt = $now;
        $proof = Verification::clean($response->body['verification'] ?? null);
        if ($proof !== null) {
            if ($connection->verification !== $proof) {
                $this->flushStartPage($site);
            }
            $connection->verification = $proof;
        }
        if ($this->badgeService->sync($connection, $connection->statusData, $now)) {
            $this->flushBadge();
        }
        $this->syncFindings($site, $key, $now);
        return '';
    }

    /**
     * Fetches the findings if there is a newer scan than the stored one, or
     * once a day (findings can be hidden in the portal without a new scan).
     */
    private function syncFindings(SiteState $site, string $key, int $now): void
    {
        $connection = $site->connection;
        $scanAt = (string)($connection->result()['last_scan_at'] ?? '');
        $stored = $connection->findings;
        if ($stored !== null && ($stored['scan_at'] ?? null) === $scanAt && $now - (int)($stored['fetched_at'] ?? 0) < self::FINDINGS_MAX_AGE) {
            return;
        }
        $response = $this->client->request('GET', '/site/v1/findings', $key, $site->url);
        if ($response->code !== 200 || !isset($response->body['findings'])) {
            return;
        }
        $connection->findings = FindingsCleaner::clean($response->body, $this->settings->portalBase(), $now);
    }

    /**
     * The start page carries the meta tag. It is added to the finished page,
     * so the page cache of TYPO3 does not hold it; clearing the cache of the
     * start page still helps caches in front of TYPO3 that listen to it.
     */
    private function flushStartPage(SiteState $site): void
    {
        if ($site->rootPageId > 0) {
            $this->flushTag('pageId_' . $site->rootPageId);
        }
    }

    /**
     * Pages that show the badge carry this tag.
     */
    private function flushBadge(): void
    {
        $this->flushTag(BadgeService::CACHE_TAG);
    }

    private function flushTag(string $tag): void
    {
        try {
            $this->cacheManager->flushCachesInGroupByTags('pages', [$tag]);
        } catch (\Throwable) {
            // A cache that cannot be cleared must not break the connection.
        }
    }
}
