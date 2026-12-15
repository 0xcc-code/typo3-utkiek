<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Api;

/**
 * Answer of the Utkiek API. Code 0 means: not reachable.
 */
final class Response
{
    /**
     * @param array<mixed> $body Decoded JSON, empty if the body was no JSON object
     */
    public function __construct(
        public readonly int $code,
        public readonly array $body = [],
        public readonly string $reason = '',
        public readonly string $raw = '',
    ) {}

    public function isUnreachable(): bool
    {
        return $this->code === 0;
    }
}
