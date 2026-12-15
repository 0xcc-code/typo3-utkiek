<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Service;

use Utkiek\Utkiek\Api\Client;
use Utkiek\Utkiek\Domain\Connection;
use Utkiek\Utkiek\Settings;

/**
 * The Utkiek badge. The image is fetched by the server, stored in the
 * database and printed as part of the page, so the browser of a visitor
 * never contacts Utkiek. Without a successful fetch for two days the badge
 * disappears, because it would show a result nobody confirmed.
 */
class BadgeService
{
    public const HIDE_AFTER = 2 * 86400;
    public const MAX_BYTES = 20000;
    public const TOKEN_PATTERN = '/^[A-Za-z0-9_-]{8,64}$/';
    public const ALIGNMENTS = ['left', 'center', 'right'];
    public const CACHE_TAG = 'tx_utkiek_badge';

    public function __construct(
        private readonly Client $client,
        private readonly Settings $settings,
    ) {}

    public static function isValidToken(mixed $token): bool
    {
        return is_string($token) && preg_match(self::TOKEN_PATTERN, $token) === 1;
    }

    /**
     * Whether a string is a small SVG image without scripts. The image is
     * only ever used as the source of an img element, where nothing in it
     * runs; this check keeps anything else out of the database.
     */
    public static function isValidSvg(mixed $svg): bool
    {
        if (!is_string($svg) || strlen($svg) > self::MAX_BYTES) {
            return false;
        }
        $svg = trim($svg);
        return str_starts_with($svg, '<svg ') && str_ends_with($svg, '</svg>') && stripos($svg, '<script') === false;
    }

    /**
     * Called after every successful fetch of the status: fetches the image
     * if the badge is switched on, removes it if not.
     *
     * @param array<string, mixed> $data Cleaned status
     * @return bool Whether the stored image changed
     */
    public function sync(Connection $connection, array $data, int $now): bool
    {
        $before = $connection->badgeToken . '|' . $connection->badgeSvg;
        $badge = is_array($data['badge'] ?? null) ? $data['badge'] : [];
        $token = !empty($badge['enabled']) ? ($badge['token'] ?? '') : '';
        if (!self::isValidToken($token)) {
            $this->clear($connection);
            return $before !== '|';
        }
        $response = $this->client->fetchPublic('/badge/' . rawurlencode($token) . '.svg', self::MAX_BYTES + 1);
        if ($response->code === 404) {
            // Utkiek says there is no badge.
            $this->clear($connection);
        } elseif ($response->code === 200 && self::isValidSvg($response->raw)) {
            $connection->badgeSvg = trim($response->raw);
            $connection->badgeToken = $token;
            $connection->badgeFetchedAt = $now;
        } elseif ($connection->badgeToken !== $token) {
            // Not reachable: an image of the same badge stays until it is too old.
            $this->clear($connection);
        }
        return $before !== $connection->badgeToken . '|' . $connection->badgeSvg;
    }

    public function clear(Connection $connection): void
    {
        $connection->badgeSvg = '';
        $connection->badgeToken = '';
        $connection->badgeFetchedAt = 0;
    }

    /**
     * Whether there is an image that may be shown right now.
     */
    public function isVisible(Connection $connection, bool $connected, int $now): bool
    {
        return $connected
            && $connection->value('badge', 'enabled') === true
            && $connection->badgeFetchedAt > 0
            && $now - $connection->badgeFetchedAt <= self::HIDE_AFTER
            && self::isValidToken($connection->badgeToken)
            && self::isValidSvg($connection->badgeSvg);
    }

    /**
     * Badge with its link to the verification page at Utkiek.
     *
     * @param string $align left, center, right or empty
     * @return string HTML, empty if there is nothing to show
     */
    public function html(Connection $connection, bool $connected, int $now, string $align = ''): string
    {
        if (!$this->isVisible($connection, $connected, $now)) {
            return '';
        }
        $svg = $connection->badgeSvg;
        $alt = 'Utkiek';
        if (preg_match('/^<svg[^>]*\saria-label="([^"<>]{1,100})"/', $svg, $match) === 1) {
            $alt = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $size = '';
        if (preg_match('/^<svg[^>]*\swidth="(\d{1,4})"[^>]*\sheight="(\d{1,3})"/', $svg, $match) === 1) {
            $size = sprintf(' width="%d" height="%d"', (int)$match[1], (int)$match[2]);
        }
        $html = sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer"><img src="data:image/svg+xml;base64,%s" alt="%s"%s></a>',
            self::escape($this->settings->portalBase() . '/badge/' . rawurlencode($connection->badgeToken)),
            base64_encode($svg),
            self::escape($alt),
            $size
        );
        if (in_array($align, self::ALIGNMENTS, true)) {
            return sprintf('<div class="utkiek-badge" style="text-align:%s">%s</div>', $align, $html);
        }
        return '<span class="utkiek-badge">' . $html . '</span>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
