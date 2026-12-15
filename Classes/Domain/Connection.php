<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Domain;

/**
 * What the extension stores for one website: the website key, the last
 * status and findings Utkiek sent, the proof of authorization, the image of
 * the badge and the state of "scan after changes".
 */
final class Connection
{
    public int $uid = 0;
    public string $siteKey = '';
    public string $siteUrl = '';
    /** @var array<string, mixed>|null Cleaned answer of GET /site/v1/status */
    public ?array $statusData = null;
    public int $statusFetchedAt = 0;
    public int $statusCheckedAt = 0;
    public string $statusError = '';
    /** Version of the extension that asked last */
    public string $statusVersion = '';
    /** @var array{token: string, meta_name: string, file_path: string}|null */
    public ?array $verification = null;
    /** @var array<string, mixed>|null Cleaned answer of GET /site/v1/findings */
    public ?array $findings = null;
    public string $badgeSvg = '';
    public string $badgeToken = '';
    public int $badgeFetchedAt = 0;
    public bool $autoscanEnabled = true;
    public string $autoscanFingerprint = '';
    public bool $autoscanPending = false;
    public int $autoscanLastTime = 0;
    public string $autoscanLastResult = '';

    public function __construct(public readonly string $siteIdentifier) {}

    /**
     * Reads a value from the stored status, e.g. value('result', 'ampel').
     */
    public function value(string $section, string $field): mixed
    {
        return $this->statusData[$section][$field] ?? null;
    }

    /**
     * Part "result" of the stored status.
     *
     * @return array<string, mixed>
     */
    public function result(): array
    {
        $result = $this->statusData['result'] ?? null;
        return is_array($result) ? $result : [];
    }

    /**
     * Forgets everything Utkiek sent (disconnect). Key and settings stay.
     */
    public function clearReceived(): void
    {
        $this->statusData = null;
        $this->statusFetchedAt = 0;
        $this->statusCheckedAt = 0;
        $this->statusError = '';
        $this->statusVersion = '';
        $this->verification = null;
        $this->findings = null;
        $this->badgeSvg = '';
        $this->badgeToken = '';
        $this->badgeFetchedAt = 0;
        $this->autoscanPending = false;
        $this->autoscanLastTime = 0;
        $this->autoscanLastResult = '';
    }

    /**
     * @param array<string, mixed> $row Row of tx_utkiek_connection
     */
    public static function fromRow(array $row): self
    {
        $connection = new self((string)($row['site_identifier'] ?? ''));
        $connection->uid = (int)($row['uid'] ?? 0);
        $connection->siteKey = (string)($row['site_key'] ?? '');
        $connection->siteUrl = (string)($row['site_url'] ?? '');
        $connection->statusData = self::decode($row['status_data'] ?? null);
        $connection->statusFetchedAt = (int)($row['status_fetched_at'] ?? 0);
        $connection->statusCheckedAt = (int)($row['status_checked_at'] ?? 0);
        $connection->statusError = (string)($row['status_error'] ?? '');
        $connection->statusVersion = (string)($row['status_version'] ?? '');
        $verification = self::decode($row['verification'] ?? null);
        $connection->verification = isset($verification['token'], $verification['meta_name'], $verification['file_path'])
            ? [
                'token' => (string)$verification['token'],
                'meta_name' => (string)$verification['meta_name'],
                'file_path' => (string)$verification['file_path'],
            ]
            : null;
        $connection->findings = self::decode($row['findings'] ?? null);
        $connection->badgeSvg = (string)($row['badge_svg'] ?? '');
        $connection->badgeToken = (string)($row['badge_token'] ?? '');
        $connection->badgeFetchedAt = (int)($row['badge_fetched_at'] ?? 0);
        $connection->autoscanEnabled = (int)($row['autoscan_enabled'] ?? 1) === 1;
        $connection->autoscanFingerprint = (string)($row['autoscan_fingerprint'] ?? '');
        $connection->autoscanPending = (int)($row['autoscan_pending'] ?? 0) === 1;
        $connection->autoscanLastTime = (int)($row['autoscan_last_time'] ?? 0);
        $connection->autoscanLastResult = (string)($row['autoscan_last_result'] ?? '');
        return $connection;
    }

    /**
     * @return array<string, int|string|null>
     */
    public function toRow(): array
    {
        return [
            'site_identifier' => $this->siteIdentifier,
            'site_key' => $this->siteKey,
            'site_url' => $this->siteUrl,
            'status_data' => self::encode($this->statusData),
            'status_fetched_at' => $this->statusFetchedAt,
            'status_checked_at' => $this->statusCheckedAt,
            'status_error' => $this->statusError,
            'status_version' => $this->statusVersion,
            'verification' => self::encode($this->verification),
            'findings' => self::encode($this->findings),
            'badge_svg' => $this->badgeSvg,
            'badge_token' => $this->badgeToken,
            'badge_fetched_at' => $this->badgeFetchedAt,
            'autoscan_enabled' => $this->autoscanEnabled ? 1 : 0,
            'autoscan_fingerprint' => $this->autoscanFingerprint,
            'autoscan_pending' => $this->autoscanPending ? 1 : 0,
            'autoscan_last_time' => $this->autoscanLastTime,
            'autoscan_last_result' => $this->autoscanLastResult,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decode(mixed $json): ?array
    {
        if (!is_string($json) || $json === '') {
            return null;
        }
        $value = json_decode($json, true);
        return is_array($value) ? $value : null;
    }

    /**
     * @param array<string, mixed>|null $value
     */
    private static function encode(?array $value): string
    {
        if ($value === null) {
            return '';
        }
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        return is_string($json) ? $json : '';
    }
}
