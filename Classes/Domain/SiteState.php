<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Domain;

/**
 * One website of this installation together with what is stored for it.
 */
final class SiteState
{
    public function __construct(
        public readonly string $identifier,
        public readonly string $label,
        /** Base address of the website as sent to Utkiek, empty if unknown */
        public readonly string $url,
        public readonly int $rootPageId,
        /** Whether the base of the website lies below a directory */
        public readonly bool $inSubdirectory,
        /** Website key from the environment variable, empty if there is none */
        public readonly string $environmentKey,
        /** Name of the environment variable that may hold the key */
        public readonly string $environmentVariable,
        public Connection $connection,
    ) {}

    public function key(): string
    {
        return $this->environmentKey !== '' ? $this->environmentKey : $this->connection->siteKey;
    }

    public function keyIsFromEnvironment(): bool
    {
        return $this->environmentKey !== '';
    }

    public function isConnected(): bool
    {
        return $this->key() !== '';
    }

    /**
     * Start of the key for display. The full key is never shown again.
     */
    public function keyPrefix(): string
    {
        return substr($this->key(), 0, 12);
    }

    public function host(): string
    {
        return (string)parse_url($this->url, PHP_URL_HOST);
    }
}
