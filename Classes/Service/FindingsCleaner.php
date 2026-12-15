<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Service;

/**
 * Reduces the answer of GET /site/v1/findings to the known fields as text,
 * numbers and booleans.
 */
final class FindingsCleaner
{
    public const MAX_ITEMS = 200;

    /**
     * @param array<mixed> $body Decoded JSON
     * @param string $portalBase Base address of the portal; links to findings
     *        are only kept if they lead there
     * @return array<string, mixed>
     */
    public static function clean(array $body, string $portalBase, int $now): array
    {
        $findings = [];
        foreach (self::items($body, 'findings') as $item) {
            $label = Sanitizer::text($item['label'] ?? '');
            if ($label === '') {
                continue;
            }
            $findings[] = [
                'label' => $label,
                'risk' => Sanitizer::text($item['risk'] ?? '') === 'high' ? 'high' : 'low',
                'area' => Sanitizer::text($item['area'] ?? ''),
                'url' => self::portalLink($item['url'] ?? '', $portalBase),
                'new' => !empty($item['new']),
            ];
        }
        $services = [];
        foreach (self::items($body, 'services') as $item) {
            $name = Sanitizer::text($item['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $services[] = [
                'name' => $name,
                'provider' => Sanitizer::text($item['provider'] ?? ''),
                'category' => Sanitizer::text($item['category'] ?? ''),
                'country' => Sanitizer::text($item['country'] ?? ''),
                'third_country' => !empty($item['third_country']),
                'new' => !empty($item['new']),
            ];
        }
        $changes = is_array($body['changes'] ?? null) ? $body['changes'] : [];
        $fixed = [];
        foreach (array_slice(is_array($changes['fixed'] ?? null) ? $changes['fixed'] : [], 0, self::MAX_ITEMS) as $title) {
            $title = is_string($title) ? Sanitizer::text($title) : '';
            if ($title !== '') {
                $fixed[] = $title;
            }
        }
        return [
            'fetched_at' => $now,
            'scan_at' => Sanitizer::text($body['scan_at'] ?? ''),
            'findings' => $findings,
            'changes' => [
                'available' => !empty($changes['available']),
                'previous_scan_at' => Sanitizer::text($changes['previous_scan_at'] ?? ''),
                'fixed' => $fixed,
            ],
            'services_available' => !empty($body['services_available']),
            'services' => $services,
            'unknown_domains' => max(0, (int)(is_scalar($body['unknown_domains'] ?? 0) ? $body['unknown_domains'] ?? 0 : 0)),
        ];
    }

    /**
     * A link into the Utkiek portal, or an empty string for anything else.
     */
    public static function portalLink(mixed $url, string $portalBase): string
    {
        if (!is_string($url) || $url === '' || strlen($url) > 2000 || preg_match('/[\s<>"\'\\\\\x00-\x1F]/', $url) === 1) {
            return '';
        }
        $parts = parse_url($url);
        $portal = parse_url($portalBase);
        if (!is_array($parts) || !is_array($portal) || !in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)) {
            return '';
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }
        $host = strtolower($parts['host'] ?? '');
        return $host !== '' && $host === strtolower($portal['host'] ?? '') ? $url : '';
    }

    /**
     * @param array<mixed> $body
     * @return list<array<mixed>>
     */
    private static function items(array $body, string $field): array
    {
        $items = is_array($body[$field] ?? null) ? $body[$field] : [];
        return array_slice(array_values(array_filter($items, 'is_array')), 0, self::MAX_ITEMS);
    }
}
