<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Widget;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Dashboard\Widgets\AdditionalCssInterface;
use TYPO3\CMS\Dashboard\Widgets\RequestAwareWidgetInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetInterface;
use Utkiek\Utkiek\Controller\ModuleController;
use Utkiek\Utkiek\Service\BadgeService;
use Utkiek\Utkiek\Service\ChangeDetector;
use Utkiek\Utkiek\Service\SiteRegistry;
use Utkiek\Utkiek\Service\StatusService;
use Utkiek\Utkiek\Settings;
use Utkiek\Utkiek\View\Presenter;
use Utkiek\Utkiek\View\TranslatorFactory;

/**
 * Dashboard widget: traffic light, open findings and the time of the last
 * and the next scan for every connected website. Only registered if
 * EXT:dashboard is installed, and shown to administrators only. Titles of
 * findings come from the API in German and are printed as text.
 */
final class StatusWidget implements WidgetInterface, RequestAwareWidgetInterface, AdditionalCssInterface
{
    private ServerRequestInterface $request;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        private readonly WidgetConfigurationInterface $configuration,
        private readonly BackendViewFactory $backendViewFactory,
        private readonly UriBuilder $uriBuilder,
        private readonly FormProtectionFactory $formProtectionFactory,
        private readonly SiteRegistry $siteRegistry,
        private readonly StatusService $statusService,
        private readonly ChangeDetector $changeDetector,
        private readonly BadgeService $badgeService,
        private readonly TranslatorFactory $translatorFactory,
        private readonly Settings $settings,
        private readonly array $options = [],
    ) {}

    public function setRequest(ServerRequestInterface $request): void
    {
        $this->request = $request;
    }

    public function renderWidgetContent(): string
    {
        $translator = $this->translatorFactory->forBackendUser();
        $presenter = new Presenter($translator, $this->settings, $this->badgeService);
        $user = $GLOBALS['BE_USER'] ?? null;
        $isAdmin = $user !== null && $user->isAdmin();
        $formProtection = $this->formProtectionFactory->createFromRequest($this->request);

        $sites = [];
        $all = $isAdmin ? $this->siteRegistry->all($this->request) : [];
        foreach ($all as $site) {
            if (!$site->isConnected()) {
                continue;
            }
            $this->statusService->refreshIfStale($site);
            $this->changeDetector->check($site);
            $status = $presenter->status($site, true);
            $status['formUrl'] = $this->url($site->identifier, 'result');
            $status['resultUrl'] = $status['formUrl'];
            $status['settingsUrl'] = $this->url($site->identifier, 'settings');
            $status['token'] = $formProtection->generateToken('utkiek', $site->identifier);
            $sites[] = $status;
        }

        $view = $this->backendViewFactory->create($this->request, ['typo3/cms-dashboard', 'utkiek/utkiek']);
        $view->assignMultiple([
            'l' => $translator->all(),
            'isAdmin' => $isAdmin,
            'sites' => $sites,
            'multiple' => count($all) > 1,
            'setupUrl' => $this->url('', 'settings'),
            'configuration' => $this->configuration,
            'options' => $this->options,
        ]);
        return $view->render('Widget/Status');
    }

    /**
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * @return list<string>
     */
    public function getCssFiles(): array
    {
        return ['EXT:utkiek/Resources/Public/Css/backend.css'];
    }

    private function url(string $site, string $view): string
    {
        return (string)$this->uriBuilder->buildUriFromRoute(ModuleController::ROUTE, array_filter(['site' => $site, 'view' => $view]));
    }
}
