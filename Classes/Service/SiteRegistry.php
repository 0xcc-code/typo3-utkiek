<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Service;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Utkiek\Utkiek\Domain\Connection;
use Utkiek\Utkiek\Domain\ConnectionRepository;
use Utkiek\Utkiek\Domain\SiteState;

/**
 * The websites of this installation. Each website (site configuration) is
 * connected on its own, because a website key belongs to exactly one domain.
 */
class SiteRegistry
{
    public const ENVIRONMENT_VARIABLE = 'UTKIEK_SITE_KEY';

    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly ConnectionRepository $connections,
    ) {}

    /**
     * @param ServerRequestInterface|null $request Backend request; its host is
     *        used for websites whose base has no host of its own
     * @return array<string, SiteState> By identifier
     */
    public function all(?ServerRequestInterface $request = null): array
    {
        $sites = $this->siteFinder->getAllSites();
        $states = [];
        foreach ($sites as $site) {
            $states[$site->getIdentifier()] = $this->state($site, $request, count($sites) === 1);
        }
        ksort($states);
        return $states;
    }

    public function get(string $identifier, ?ServerRequestInterface $request = null): ?SiteState
    {
        return $this->all($request)[$identifier] ?? null;
    }

    /**
     * State of the website a frontend request belongs to.
     */
    public function forSite(Site $site): SiteState
    {
        return $this->state($site, null, count($this->siteFinder->getAllSites()) === 1);
    }

    /**
     * Name of the environment variable for the key of a website:
     * UTKIEK_SITE_KEY_<IDENTIFIER>, e.g. UTKIEK_SITE_KEY_MAIN.
     */
    public static function environmentVariable(string $identifier): string
    {
        $suffix = strtoupper((string)preg_replace('/[^A-Za-z0-9]+/', '_', $identifier));
        return self::ENVIRONMENT_VARIABLE . '_' . trim($suffix, '_');
    }

    private function state(Site $site, ?ServerRequestInterface $request, bool $onlySite): SiteState
    {
        $identifier = $site->getIdentifier();
        $connection = $this->connections->findBySite($identifier) ?? new Connection($identifier);
        $variable = self::environmentVariable($identifier);
        $key = $this->environment($variable);
        if ($key === '' && $onlySite) {
            // With a single website the short name works as well.
            $key = $this->environment(self::ENVIRONMENT_VARIABLE);
        }

        $base = $site->getBase();
        $url = '';
        if ($base->getHost() !== '') {
            $scheme = $base->getScheme() !== '' ? $base->getScheme() : 'https';
            $url = $scheme . '://' . $base->getAuthority() . '/';
        } elseif ($connection->siteUrl !== '') {
            $url = $connection->siteUrl;
        } elseif ($request !== null && $request->getUri()->getHost() !== '') {
            $url = $request->getUri()->getScheme() . '://' . $request->getUri()->getAuthority() . '/';
        }
        $title = trim((string)($site->getConfiguration()['websiteTitle'] ?? ''));

        return new SiteState(
            $identifier,
            $title !== '' ? $title . ' (' . $identifier . ')' : $identifier,
            $url,
            $site->getRootPageId(),
            trim($base->getPath(), '/') !== '',
            $key,
            $variable,
            $connection,
        );
    }

    private function environment(string $variable): string
    {
        $value = getenv($variable);
        return is_string($value) ? trim($value) : '';
    }
}
