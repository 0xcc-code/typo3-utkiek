<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Middleware;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use Utkiek\Utkiek\Service\SiteRegistry;

/**
 * Proof of authorization as a file: answers
 * /.well-known/utkiek-verification.txt on the domain of a connected website
 * with the token, without a route in the site configuration and without a
 * file on disk. Reads the database only, no request leaves the website.
 */
final class VerificationFile implements MiddlewareInterface
{
    public function __construct(
        private readonly SiteRegistry $siteRegistry,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly StreamFactoryInterface $streamFactory,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        if (!str_starts_with($path, '/.well-known/')) {
            return $handler->handle($request);
        }
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return $handler->handle($request);
        }
        $state = $this->siteRegistry->forSite($site);
        $proof = $state->isConnected() ? $state->connection->verification : null;
        if ($proof === null || $path !== $proof['file_path']) {
            return $handler->handle($request);
        }
        return $this->responseFactory->createResponse(200)
            ->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, max-age=0')
            ->withHeader('X-Robots-Tag', 'noindex')
            ->withBody($this->streamFactory->createStream($proof['token']));
    }
}
