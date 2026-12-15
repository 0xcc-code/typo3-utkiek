<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use Utkiek\Utkiek\Service\SiteRegistry;
use Utkiek\Utkiek\Service\Verification;

/**
 * Proof of authorization as a meta tag on the start page of a connected
 * website (root page, default language). The tag is added to the finished
 * page, so it appears and disappears at once, whether the page comes from
 * the page cache of TYPO3 or not. Reads the database only.
 */
final class VerificationMetaTag implements MiddlewareInterface
{
    private const MAX_BYTES = 5000000;

    public function __construct(
        private readonly SiteRegistry $siteRegistry,
        private readonly StreamFactoryInterface $streamFactory,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        $site = $request->getAttribute('site');
        $routing = $request->getAttribute('routing');
        $language = $request->getAttribute('language');
        if (
            !$site instanceof Site || !$routing instanceof PageArguments || !$language instanceof SiteLanguage
            || $response->getStatusCode() !== 200
            || $routing->getPageId() !== $site->getRootPageId()
            || (int)$routing->getPageType() !== 0
            || $language->getLanguageId() !== $site->getDefaultLanguage()->getLanguageId()
            || !str_starts_with(strtolower($response->getHeaderLine('Content-Type')), 'text/html')
        ) {
            return $response;
        }
        $state = $this->siteRegistry->forSite($site);
        $proof = $state->isConnected() ? $state->connection->verification : null;
        if ($proof === null) {
            return $response;
        }
        $body = $response->getBody();
        $size = $body->getSize();
        if ($size !== null && $size > self::MAX_BYTES) {
            return $response;
        }
        $html = (string)$body;
        $tag = Verification::metaTag($proof);
        if (str_contains($html, $tag)) {
            return $response;
        }
        $html = preg_replace('/<head(\s[^>]*)?>/i', '$0' . "\n" . addcslashes($tag, '\\$'), $html, 1, $count);
        if (!is_string($html) || $count !== 1) {
            return $response;
        }
        return $response->withBody($this->streamFactory->createStream($html));
    }
}
