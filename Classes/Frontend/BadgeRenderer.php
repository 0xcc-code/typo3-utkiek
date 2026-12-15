<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Frontend;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use Utkiek\Utkiek\Service\BadgeService;
use Utkiek\Utkiek\Service\SiteRegistry;

/**
 * Prints the Utkiek badge of the current website: content element
 * "Utkiek Badge" and TypoScript object lib.utkiekBadge. The image comes from
 * the database, no request leaves the website. Prints nothing if there is
 * no badge to show.
 */
final class BadgeRenderer
{
    private ?ContentObjectRenderer $contentObject = null;

    public function __construct(
        private readonly SiteRegistry $siteRegistry,
        private readonly BadgeService $badgeService,
    ) {}

    public function setContentObjectRenderer(ContentObjectRenderer $contentObject): void
    {
        $this->contentObject = $contentObject;
    }

    /**
     * @param array<string, mixed> $configuration TypoScript: align = left|center|right,
     *        alignField = name of a field of the current record that holds the alignment
     */
    #[AsAllowedCallable]
    public function render(string $content, array $configuration, ServerRequestInterface $request): string
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return '';
        }
        $now = time();
        $state = $this->siteRegistry->forSite($site);
        $connection = $state->connection;

        // The page is cached with the badge: the tag lets the extension clear
        // these pages when the image changes, the lifetime ends the cache
        // when the image becomes too old to be shown.
        $lifetime = $connection->badgeFetchedAt > 0 ? $connection->badgeFetchedAt + BadgeService::HIDE_AFTER - $now : 0;
        $this->tagCache($request, $lifetime > 0 ? $lifetime : 3600);

        $align = (string)($configuration['align'] ?? '');
        $field = (string)($configuration['alignField'] ?? '');
        if ($field !== '' && $this->contentObject !== null) {
            $align = (string)($this->contentObject->data[$field] ?? '');
        }
        return $this->badgeService->html($connection, $state->isConnected(), $now, $align);
    }

    private function tagCache(ServerRequestInterface $request, int $lifetime): void
    {
        $collector = $request->getAttribute('frontend.cache.collector');
        if (is_object($collector) && method_exists($collector, 'addCacheTags') && class_exists(CacheTag::class)) {
            $collector->addCacheTags(new CacheTag(BadgeService::CACHE_TAG, $lifetime));
        }
    }
}
