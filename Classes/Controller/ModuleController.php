<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use Utkiek\Utkiek\Command\RefreshCommand;
use Utkiek\Utkiek\Domain\SiteState;
use Utkiek\Utkiek\Service\BadgeService;
use Utkiek\Utkiek\Service\ChangeDetector;
use Utkiek\Utkiek\Service\SiteRegistry;
use Utkiek\Utkiek\Service\StatusService;
use Utkiek\Utkiek\Settings;
use Utkiek\Utkiek\View\Presenter;
use Utkiek\Utkiek\View\TranslatorFactory;

/**
 * Backend module "Utkiek": the result of the last scan and the settings of
 * each website (connect with a website key, check, disconnect). For
 * administrators only. Every action is a POST request with a token of the
 * form protection of the backend.
 */
#[AsController]
final class ModuleController
{
    public const ROUTE = 'site_utkiek';
    private const ACTIONS = ['connect', 'disconnect', 'refresh', 'verify', 'rescan', 'autoscan_on', 'autoscan_off'];
    private const VIEWS = ['result', 'settings'];
    private const TOKEN_FORM = 'utkiek';

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly UriBuilder $uriBuilder,
        private readonly FormProtectionFactory $formProtectionFactory,
        private readonly FlashMessageService $flashMessageService,
        private readonly PageRenderer $pageRenderer,
        private readonly Registry $registry,
        private readonly SiteRegistry $siteRegistry,
        private readonly StatusService $statusService,
        private readonly ChangeDetector $changeDetector,
        private readonly BadgeService $badgeService,
        private readonly TranslatorFactory $translatorFactory,
        private readonly Settings $settings,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $translator = $this->translatorFactory->forBackendUser();
        $presenter = new Presenter($translator, $this->settings, $this->badgeService);
        $sites = $this->siteRegistry->all($request);
        $query = $request->getQueryParams();
        $body = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        $identifier = (string)($body['site'] ?? $query['site'] ?? '');
        $site = $sites[$identifier] ?? (reset($sites) ?: null);
        $view = (string)($body['view'] ?? $query['view'] ?? '');

        if ($request->getMethod() === 'POST') {
            $code = $site !== null ? $this->act($request, $site, $body) : 'failed';
            $message = $presenter->message($code);
            $this->flash($message['text'], $message['severity']);
            if (in_array($code, ['connected', 'connected_pending', 'disconnected'], true)) {
                $view = 'settings';
            }
            return new RedirectResponse($this->url($site?->identifier ?? '', $view), 303);
        }

        $template = $this->moduleTemplateFactory->create($request);
        $template->setTitle('Utkiek');
        $this->pageRenderer->addCssFile('EXT:utkiek/Resources/Public/Css/backend.css');

        $variables = [
            'l' => $translator->all(),
            'site' => null,
            'sites' => [],
            'mode' => 'none',
            'view' => 'settings',
        ];
        if ($site !== null) {
            if ($site->isConnected()) {
                $this->statusService->refreshIfStale($site);
                $this->changeDetector->check($site);
            }
            $connected = $site->isConnected();
            $hasResult = $connected && $site->connection->statusData !== null;
            if (!in_array($view, self::VIEWS, true)) {
                $view = $hasResult && $site->connection->statusError !== StatusService::ERROR_INVALID_KEY
                    && $site->connection->statusError !== StatusService::ERROR_SITE_MISMATCH ? 'result' : 'settings';
            }
            if (!$connected) {
                $view = 'settings';
            }
            foreach ($sites as $other) {
                $variables['sites'][] = [
                    'label' => $other->label,
                    'url' => $this->url($other->identifier, ''),
                    'active' => $other->identifier === $site->identifier,
                    'connected' => $other->isConnected(),
                ];
            }
            $variables['site'] = [
                'identifier' => $site->identifier,
                'label' => $site->label,
                'url' => $site->url,
                'inSubdirectory' => $site->inSubdirectory,
            ];
            $variables['mode'] = $connected ? 'connected' : 'setup';
            $variables['view'] = $view;
            $variables['multiple'] = count($sites) > 1;
            $variables['formUrl'] = $this->url($site->identifier, $view);
            $variables['token'] = $this->formProtectionFactory->createFromRequest($request)->generateToken(self::TOKEN_FORM, $site->identifier);
            $variables['resultUrl'] = $this->url($site->identifier, 'result');
            $variables['settingsUrl'] = $this->url($site->identifier, 'settings');
            $variables['update'] = $presenter->updateHint($site);
            if (!$connected) {
                $variables['setup'] = $presenter->setup($site);
            } else {
                $variables['status'] = $presenter->status($site, false) + [
                    'formUrl' => $variables['formUrl'],
                    'token' => $variables['token'],
                    'resultUrl' => $variables['resultUrl'],
                    'settingsUrl' => $variables['settingsUrl'],
                ];
                $variables['result'] = $presenter->result($site);
                $variables['settings'] = $presenter->settings($site);
                $variables['scheduler'] = $this->schedulerHint($site);
            }
        }
        $template->assignMultiple($variables);
        return $template->renderResponse('Module/Index');
    }

    /**
     * Runs an action and names its result.
     *
     * @param array<mixed> $body
     * @return string Code of Presenter::message()
     */
    private function act(ServerRequestInterface $request, SiteState $site, array $body): string
    {
        $action = (string)($body['action'] ?? '');
        $user = $GLOBALS['BE_USER'] ?? null;
        // Not "token": that name belongs to the token of the backend route.
        $token = (string)($body['utkiek_token'] ?? '');
        if (
            $user === null || !$user->isAdmin() || !in_array($action, self::ACTIONS, true)
            || !$this->formProtectionFactory->createFromRequest($request)->validateToken($token, self::TOKEN_FORM, $site->identifier)
        ) {
            return 'not_allowed';
        }
        if ($action === 'connect') {
            if ($site->keyIsFromEnvironment()) {
                return 'failed';
            }
            return $this->statusService->connect($site, trim((string)($body['site_key'] ?? '')));
        }
        if (!$site->isConnected()) {
            return 'failed';
        }
        switch ($action) {
            case 'disconnect':
                if ($site->keyIsFromEnvironment()) {
                    return 'failed';
                }
                $this->statusService->disconnect($site);
                return 'disconnected';
            case 'refresh':
                $error = $this->statusService->refresh($site);
                return $error === '' ? 'refreshed' : $error;
            case 'verify':
                $result = $this->statusService->verify($site);
                return ['verified' => 'verified', 'missing' => 'verify_failed', 'limit' => 'verify_limit'][$result] ?? $result;
            case 'rescan':
                return Presenter::scanMessageCode($this->statusService->rescan($site));
            case 'autoscan_on':
                $this->changeDetector->setEnabled($site, true);
                return 'autoscan_on';
            default:
                $this->changeDetector->setEnabled($site, false);
                return 'autoscan_off';
        }
    }

    /**
     * Hint to set up the console command, if the badge depends on it and it
     * has not run for two days.
     *
     * @return array{show: bool, command: string}
     */
    private function schedulerHint(SiteState $site): array
    {
        $lastRun = (int)$this->registry->get(RefreshCommand::REGISTRY_NAMESPACE, RefreshCommand::REGISTRY_LAST_RUN, 0);
        return [
            'show' => $site->connection->value('badge', 'enabled') === true && time() - $lastRun > BadgeService::HIDE_AFTER,
            'command' => 'vendor/bin/typo3 utkiek:refresh',
        ];
    }

    private function url(string $site, string $view): string
    {
        $parameters = array_filter(['site' => $site, 'view' => in_array($view, self::VIEWS, true) ? $view : '']);
        return (string)$this->uriBuilder->buildUriFromRoute(self::ROUTE, $parameters);
    }

    private function flash(string $text, string $severity): void
    {
        $severities = [
            'ok' => ContextualFeedbackSeverity::OK,
            'info' => ContextualFeedbackSeverity::INFO,
            'warning' => ContextualFeedbackSeverity::WARNING,
            'error' => ContextualFeedbackSeverity::ERROR,
        ];
        $message = new FlashMessage($text, '', $severities[$severity] ?? ContextualFeedbackSeverity::INFO, true);
        $this->flashMessageService->getMessageQueueByIdentifier()->enqueue($message);
    }
}
