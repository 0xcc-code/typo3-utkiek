<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Api;

use TYPO3\CMS\Core\Http\RequestFactory;
use Utkiek\Utkiek\Settings;
use Utkiek\Utkiek\Version;

/**
 * Talks to the Utkiek API (/site/v1). Nothing here runs for visitors of the
 * website: requests are only sent from the backend and from the console
 * command, and only once a website key has been entered.
 */
class Client
{
    public const KEY_PATTERN = '/^utks_[A-Za-z0-9_-]{20,100}$/';
    public const TIMEOUT = 8;
    public const TIMEOUT_VERIFY = 20;
    private const MAX_BODY_BYTES = 2000000;

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly Settings $settings,
    ) {}

    /**
     * Whether a string looks like a website key.
     */
    public static function isValidKey(string $key): bool
    {
        return preg_match(self::KEY_PATTERN, $key) === 1;
    }

    public static function userAgent(): string
    {
        return 'Utkiek-TYPO3/' . Version::VERSION;
    }

    /**
     * Sends a request to /site/v1.
     *
     * @param string $method HTTP method
     * @param string $path Path below the API base, e.g. /site/v1/status
     * @param string $key Website key
     * @param string $siteUrl Base address of the website the key belongs to
     */
    public function request(string $method, string $path, string $key, string $siteUrl, int $timeout = self::TIMEOUT): Response
    {
        if (!self::isValidKey($key)) {
            return new Response(401);
        }
        return $this->send($method, $this->settings->apiBase() . $path, [
            'Authorization' => 'Bearer ' . $key,
            'Accept' => 'application/json',
            'X-Utkiek-Site' => $siteUrl,
            'User-Agent' => self::userAgent(),
        ], $timeout, self::MAX_BODY_BYTES);
    }

    /**
     * Fetches a public file of the API without a key (image of the badge).
     */
    public function fetchPublic(string $path, int $maxBytes): Response
    {
        return $this->send('GET', $this->settings->apiBase() . $path, [
            'User-Agent' => self::userAgent(),
        ], self::TIMEOUT, $maxBytes);
    }

    /**
     * @param array<string, string> $headers
     */
    private function send(string $method, string $url, array $headers, int $timeout, int $maxBytes): Response
    {
        try {
            $response = $this->requestFactory->request($url, $method, [
                'headers' => $headers,
                'timeout' => $timeout,
                'connect_timeout' => min($timeout, self::TIMEOUT),
                'allow_redirects' => false,
                'http_errors' => false,
            ]);
            $stream = $response->getBody();
            $raw = '';
            while (!$stream->eof() && strlen($raw) <= $maxBytes) {
                $chunk = $stream->read(8192);
                if ($chunk === '') {
                    break;
                }
                $raw .= $chunk;
            }
        } catch (\Throwable) {
            return new Response(0);
        }
        $body = strlen($raw) <= $maxBytes ? json_decode($raw, true) : null;
        return new Response(
            $response->getStatusCode(),
            is_array($body) ? $body : [],
            strtolower(trim($response->getHeaderLine('X-Reject-Reason'))),
            $raw,
        );
    }
}
