<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Service;

/**
 * Reduces answers of the Utkiek API to plain text, numbers and booleans.
 * Texts from the API (titles, areas, services) are German plain text and are
 * never used as HTML; the templates escape them again on output.
 */
final class Sanitizer
{
    public const MAX_TEXT_LENGTH = 500;
    private const MAX_ITEMS = 50;
    private const MAX_DEPTH = 4;

    /**
     * One line of plain text: no tags, no control characters, no line breaks.
     */
    public static function text(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $text = (string)$value;
        if ($text === '' || !mb_check_encoding($text, 'UTF-8')) {
            return '';
        }
        $text = strip_tags($text);
        $text = (string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text);
        $text = (string)preg_replace('/\s+/u', ' ', $text);
        return trim(mb_substr($text, 0, self::MAX_TEXT_LENGTH, 'UTF-8'));
    }

    /**
     * A name of a field: lower case letters, digits, underscore and hyphen.
     */
    public static function key(mixed $value): string
    {
        return is_scalar($value) ? (string)preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$value)) : '';
    }

    /**
     * A whole answer: known types only, limited in size and depth.
     */
    public static function tree(mixed $value, int $depth = 0): mixed
    {
        if (is_array($value)) {
            if ($depth > self::MAX_DEPTH) {
                return [];
            }
            $cleaned = [];
            foreach (array_slice($value, 0, self::MAX_ITEMS, true) as $key => $item) {
                $cleaned[is_int($key) ? $key : self::key($key)] = self::tree($item, $depth + 1);
            }
            return $cleaned;
        }
        if (is_bool($value) || is_int($value) || $value === null) {
            return $value;
        }
        return self::text($value);
    }

    /**
     * Whether a version has the form Utkiek uses (1.2.3).
     */
    public static function isVersion(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9]{1,6}(\.[0-9]{1,6}){0,3}$/', $value) === 1;
    }
}
