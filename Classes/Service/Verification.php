<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Service;

/**
 * Proof of authorization: what the API says about it, checked before it is
 * stored. The website shows it as a meta tag on its start page and as a
 * file below /.well-known/.
 */
final class Verification
{
    public const DEFAULT_META_NAME = 'utkiek-verification';
    public const DEFAULT_FILE_PATH = '/.well-known/utkiek-verification.txt';

    /**
     * @param mixed $verification Part "verification" of the status
     * @return array{token: string, meta_name: string, file_path: string}|null
     */
    public static function clean(mixed $verification): ?array
    {
        if (!is_array($verification)) {
            return null;
        }
        $token = is_string($verification['token'] ?? null) ? $verification['token'] : '';
        if (preg_match('/^[A-Za-z0-9_-]{8,128}$/', $token) !== 1) {
            return null;
        }
        $metaName = is_string($verification['meta_name'] ?? null) ? $verification['meta_name'] : '';
        $filePath = is_string($verification['file_path'] ?? null) ? $verification['file_path'] : '';
        return [
            'token' => $token,
            'meta_name' => preg_match('/^[a-z0-9-]{1,64}$/', $metaName) === 1 ? $metaName : self::DEFAULT_META_NAME,
            'file_path' => preg_match('#^/\.well-known/[a-z0-9.-]{1,64}$#', $filePath) === 1 ? $filePath : self::DEFAULT_FILE_PATH,
        ];
    }

    /**
     * The meta tag for the start page.
     *
     * @param array{token: string, meta_name: string, file_path: string} $proof
     */
    public static function metaTag(array $proof): string
    {
        return sprintf(
            '<meta name="%s" content="%s">',
            htmlspecialchars($proof['meta_name'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            htmlspecialchars($proof['token'], ENT_QUOTES | ENT_HTML5, 'UTF-8')
        );
    }
}
