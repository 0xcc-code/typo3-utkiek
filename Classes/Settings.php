<?php

declare(strict_types=1);

namespace Utkiek\Utkiek;

/**
 * Addresses of the Utkiek service. Fixed, except for tests: the environment
 * variables UTKIEK_API_BASE and UTKIEK_PORTAL_BASE or the entries apiBase and
 * portalBase in $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['utkiek'].
 */
final class Settings
{
    public const DEFAULT_API_BASE = 'https://utkiek.eu/api';
    public const DEFAULT_PORTAL_BASE = 'https://utkiek.eu';

    /**
     * Base address of the API, without a slash at the end.
     */
    public function apiBase(): string
    {
        return $this->value('UTKIEK_API_BASE', 'apiBase', self::DEFAULT_API_BASE);
    }

    /**
     * Base address of the portal, used for links only.
     */
    public function portalBase(): string
    {
        return $this->value('UTKIEK_PORTAL_BASE', 'portalBase', self::DEFAULT_PORTAL_BASE);
    }

    private function value(string $variable, string $option, string $default): string
    {
        $value = getenv($variable);
        if (!is_string($value) || $value === '') {
            $value = $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['utkiek'][$option] ?? '';
        }
        if (!is_string($value) || preg_match('#^https?://[^\s<>"\']+$#', $value) !== 1) {
            $value = $default;
        }
        return rtrim($value, '/');
    }
}
