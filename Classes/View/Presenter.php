<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\View;

use Utkiek\Utkiek\Domain\SiteState;
use Utkiek\Utkiek\Service\BadgeService;
use Utkiek\Utkiek\Service\ChangeDetector;
use Utkiek\Utkiek\Service\StatusService;
use Utkiek\Utkiek\Settings;

/**
 * Turns the stored state of a website into what the templates show: plain
 * texts, numbers and flags. Nothing here is HTML except the badge, which
 * BadgeService builds and escapes; the templates escape everything else.
 * Texts from the API (titles, areas, services) are German and passed on as
 * text.
 */
final class Presenter
{
    private const AMPEL = ['gruen' => 'ampel_green', 'gelb' => 'ampel_yellow', 'rot' => 'ampel_red'];
    private const PLANS = ['free' => 'Free', 'professional' => 'Professional', 'agency' => 'Agency'];
    private const SCAN_RESULTS = ['started', 'plan', 'wait', 'running', 'unverified', 'email', 'inactive', 'invalid_key', 'unreachable'];

    private readonly DateFormatter $dates;

    public function __construct(
        private readonly Translator $translator,
        private readonly Settings $settings,
        private readonly BadgeService $badgeService,
    ) {
        $this->dates = new DateFormatter($translator->isGerman());
    }

    /**
     * Text and severity for the result of an action.
     *
     * @return array{severity: string, text: string}
     */
    public function message(string $code): array
    {
        $severities = [
            'connected' => 'ok',
            'connected_pending' => 'warning',
            'verified' => 'ok',
            'verify_failed' => 'warning',
            'verify_limit' => 'warning',
            'refreshed' => 'ok',
            'disconnected' => 'ok',
            'key_format' => 'error',
            'invalid_key' => 'error',
            'site_mismatch' => 'error',
            'unreachable' => 'error',
            'failed' => 'error',
            'upgrade_required' => 'error',
            'scan_started' => 'ok',
            'scan_running' => 'warning',
            'scan_wait' => 'warning',
            'scan_unverified' => 'warning',
            'scan_inactive' => 'warning',
            'scan_email' => 'warning',
            'autoscan_on' => 'ok',
            'autoscan_off' => 'ok',
            'not_allowed' => 'error',
        ];
        if (!isset($severities[$code])) {
            $code = 'failed';
        }
        return [
            'severity' => $severities[$code],
            'text' => $code === 'upgrade_required' ? $this->translator->get('update_required') : $this->translator->get('msg_' . $code),
        ];
    }

    /**
     * Message code for the result of "Scan now".
     */
    public static function scanMessageCode(string $result): string
    {
        $codes = [
            'started' => 'scan_started',
            'running' => 'scan_running',
            'wait' => 'scan_wait',
            'unverified' => 'scan_unverified',
            'inactive' => 'scan_inactive',
            'email' => 'scan_email',
            'invalid_key' => 'invalid_key',
            'unreachable' => 'unreachable',
        ];
        return $codes[$result] ?? 'failed';
    }

    /**
     * Hint if Utkiek asks for a newer version of the extension.
     *
     * @return array{severity: string, text: string}|null
     */
    public function updateHint(SiteState $site): ?array
    {
        $level = $site->isConnected() ? StatusService::updateLevel($site->connection) : '';
        if ($level === '') {
            return null;
        }
        return $level === StatusService::UPDATE_REQUIRED
            ? ['severity' => 'error', 'text' => $this->translator->get('update_required')]
            : ['severity' => 'info', 'text' => $this->translator->get('update_recommended')];
    }

    /**
     * What is wrong with the key or the proof, if anything.
     */
    public function problem(SiteState $site): string
    {
        if (!$site->isConnected()) {
            return '';
        }
        $connection = $site->connection;
        if ($connection->statusError === StatusService::ERROR_INVALID_KEY) {
            return $this->translator->get('problem_invalid_key');
        }
        if ($connection->statusError === StatusService::ERROR_SITE_MISMATCH) {
            return $this->translator->get('problem_site_mismatch');
        }
        if ($connection->value('verification', 'status') === 'grace') {
            return $this->translator->get('problem_grace', $this->dates->date($connection->value('verification', 'grace_until')));
        }
        return '';
    }

    /**
     * Traffic light, numbers, times and what can be done: the part the
     * result view and the dashboard widget share.
     *
     * @return array<string, mixed>
     */
    public function status(SiteState $site, bool $inWidget, ?int $now = null): array
    {
        $now ??= time();
        $connection = $site->connection;
        $view = [
            'site' => $site->identifier,
            'siteLabel' => $site->label,
            'connected' => $site->isConnected(),
            'broken' => false,
            'loading' => false,
            'update' => $this->updateHint($site),
            'messages' => [],
            'showSettingsLink' => false,
            'hasResult' => false,
            'ampel' => null,
            'areas' => [],
            'topFindings' => [],
            'noResult' => false,
            'times' => [],
            'locked' => '',
            'canScan' => false,
            'wait' => '',
            'portalUrl' => '',
            'plansUrl' => $this->settings->portalBase() . '/plans',
            'stale' => '',
        ];
        if (!$view['connected']) {
            return $view;
        }
        if (in_array($connection->statusError, [StatusService::ERROR_INVALID_KEY, StatusService::ERROR_SITE_MISMATCH], true)) {
            $view['broken'] = true;
            return $view;
        }
        if ($connection->statusData === null) {
            $view['loading'] = true;
            return $view;
        }

        $result = $connection->result();
        $ampel = $result['ampel'] ?? null;
        $verified = $connection->value('verification', 'status') !== 'pending';
        $active = $connection->value('site', 'active') !== false;
        $running = !empty($result['scan_running']);
        $hasResult = is_string($ampel) && $ampel !== '';
        $waitUntil = DateFormatter::timestamp($result['rescan_available_at'] ?? null);
        $view['hasResult'] = $hasResult;

        if (!$active) {
            $view['messages'][] = $this->translator->get('site_inactive');
        } elseif (!$verified) {
            $view['messages'][] = $this->translator->get('not_verified_yet');
            $view['showSettingsLink'] = true;
        }

        if ($hasResult) {
            $view['ampel'] = $this->ampel($result);
            foreach (is_array($result['areas'] ?? null) ? $result['areas'] : [] as $area) {
                if (is_array($area) && is_string($area['label'] ?? null) && $area['label'] !== '') {
                    $view['areas'][] = [
                        'label' => $area['label'],
                        'class' => $this->ampelClass($area['ampel'] ?? null),
                        'text' => $this->ampelLabel($area['ampel'] ?? null),
                    ];
                }
            }
            if ($inWidget) {
                foreach (is_array($result['top_findings'] ?? null) ? $result['top_findings'] : [] as $finding) {
                    if (is_array($finding) && is_string($finding['label'] ?? null) && $finding['label'] !== '') {
                        $view['topFindings'][] = $this->risk(($finding['risk'] ?? '') === 'high') + ['label' => $finding['label']];
                    }
                }
            }
        } elseif ($active && $verified && !$running) {
            $view['noResult'] = true;
        }

        if ($running) {
            $view['times'][] = $this->translator->get('scan_running_text');
        } else {
            $last = $this->dates->datetime($result['last_scan_at'] ?? null);
            $next = $this->dates->date($result['next_scan_on'] ?? null);
            if ($last !== '') {
                $view['times'][] = $this->translator->get('last_scan', $last);
            }
            if ($next !== '') {
                $view['times'][] = $this->translator->get('next_scan', $next);
            }
        }

        $locked = is_int($result['locked_checks'] ?? null) ? $result['locked_checks'] : 0;
        if ($locked > 0) {
            $view['locked'] = $this->translator->plural('locked_checks', $locked);
        }

        if ($active && $verified && !$running) {
            if ($waitUntil !== null && $waitUntil > $now) {
                $view['wait'] = $this->translator->get('next_manual_scan', $this->dates->datetime($waitUntil));
            } else {
                $view['canScan'] = true;
            }
        }
        $view['portalUrl'] = $this->link($connection->value('site', 'portal_url'));

        if ($connection->statusError !== '' && $connection->statusError !== StatusService::ERROR_UPGRADE && $connection->statusFetchedAt > 0) {
            $view['stale'] = $this->translator->get('stale_status', $this->dates->datetime($connection->statusFetchedAt));
        }
        return $view;
    }

    /**
     * The result view: changes since the previous scan, all findings by
     * area, third-party services.
     *
     * @return array<string, mixed>
     */
    public function result(SiteState $site): array
    {
        $stored = $site->connection->findings;
        $view = ['available' => false, 'changes' => null, 'groups' => [], 'noFindings' => false, 'services' => null, 'asOf' => ''];
        if ($stored === null || ($stored['scan_at'] ?? '') === '' || $site->connection->statusData === null) {
            return $view;
        }
        $view['available'] = true;
        $findings = is_array($stored['findings'] ?? null) ? $stored['findings'] : [];
        $services = is_array($stored['services'] ?? null) ? $stored['services'] : [];

        $changes = is_array($stored['changes'] ?? null) ? $stored['changes'] : [];
        if (!empty($changes['available'])) {
            $newFindings = [];
            foreach ($findings as $finding) {
                if (!empty($finding['new'])) {
                    $newFindings[] = (string)$finding['label'];
                }
            }
            $newServices = [];
            foreach ($services as $service) {
                if (!empty($service['new'])) {
                    $newServices[] = ($service['provider'] ?? '') !== '' ? $service['name'] . ' (' . $service['provider'] . ')' : (string)$service['name'];
                }
            }
            $fixed = array_values(array_filter(is_array($changes['fixed'] ?? null) ? $changes['fixed'] : [], 'is_string'));
            $previous = $this->dates->datetime($changes['previous_scan_at'] ?? null);
            $view['changes'] = [
                'previous' => $previous !== '' ? $this->translator->get('previous_scan', $previous) : '',
                'nothing' => $newFindings === [] && $newServices === [] && $fixed === [],
                'newFindings' => $newFindings,
                'newServices' => $newServices,
                'fixed' => $fixed,
            ];
        }

        $groups = [];
        foreach ($findings as $finding) {
            $area = (string)($finding['area'] ?? '');
            $groups[$area] ??= ['area' => $area, 'items' => []];
            $groups[$area]['items'][] = $this->risk(($finding['risk'] ?? '') === 'high') + [
                'label' => (string)($finding['label'] ?? ''),
                'new' => !empty($finding['new']),
                'url' => $this->link($finding['url'] ?? ''),
            ];
        }
        $view['groups'] = array_values($groups);
        $view['noFindings'] = $groups === [];

        if (!empty($stored['services_available'])) {
            $unknown = (int)($stored['unknown_domains'] ?? 0);
            $items = [];
            foreach ($services as $service) {
                $items[] = [
                    'name' => (string)($service['name'] ?? ''),
                    'provider' => (string)($service['provider'] ?? ''),
                    'category' => (string)($service['category'] ?? ''),
                    'country' => (string)($service['country'] ?? ''),
                    'thirdCountry' => !empty($service['third_country']),
                    'new' => !empty($service['new']),
                ];
            }
            $view['services'] = [
                'none' => $items === [] && $unknown === 0,
                'items' => $items,
                'unknown' => $unknown > 0 ? $this->translator->plural('unknown_domains', $unknown) : '',
            ];
        }
        $view['asOf'] = $this->translator->get('as_of', $this->dates->datetime((int)($stored['fetched_at'] ?? 0)));
        return $view;
    }

    /**
     * The settings view of a connected website.
     *
     * @return array<string, mixed>
     */
    public function settings(SiteState $site, ?int $now = null): array
    {
        $now ??= time();
        $connection = $site->connection;
        $data = $connection->statusData;
        $notices = [];
        $problem = $this->problem($site);
        if (in_array($connection->statusError, [StatusService::ERROR_INVALID_KEY, StatusService::ERROR_SITE_MISMATCH], true)) {
            $notices[] = ['severity' => 'error', 'text' => $problem];
        } elseif ($connection->statusError !== '' && $connection->statusError !== StatusService::ERROR_UPGRADE) {
            $notices[] = ['severity' => 'warning', 'text' => $this->translator->get('unreachable_last')];
        }
        if ($connection->statusError === '' && $problem !== '') {
            $notices[] = ['severity' => 'warning', 'text' => $problem];
        }

        $rows = [];
        if ($data !== null) {
            $rows[] = ['label' => $this->translator->get('row_website'), 'value' => (string)$connection->value('site', 'url')];
            $plan = self::PLANS[$connection->value('plan', 'name')] ?? '';
            $trial = $this->dates->date($connection->value('plan', 'trial_ends_on'));
            if ($trial !== '') {
                $plan = $this->translator->get('plan_trial', $plan, $trial);
            }
            $rows[] = ['label' => $this->translator->get('row_plan'), 'value' => $plan];
            $rows[] = ['label' => $this->translator->get('row_proof'), 'value' => $this->verificationLabel($site)];
            if ($connection->value('site', 'active') === false) {
                $rows[] = ['label' => $this->translator->get('row_state'), 'value' => $this->translator->get('state_inactive')];
            }
        }
        $rows[] = ['label' => $this->translator->get('row_key'), 'value' => $site->keyPrefix() . '…'];
        if ($connection->statusFetchedAt > 0) {
            $rows[] = ['label' => $this->translator->get('row_last_update'), 'value' => $this->dates->datetime($connection->statusFetchedAt)];
        }

        $summary = null;
        if ($data !== null) {
            $result = $connection->result();
            $ampel = $this->ampel($result);
            $running = !empty($result['scan_running']);
            $last = $ampel !== null ? $this->dates->datetime($result['last_scan_at'] ?? null) : '';
            $summary = [
                'running' => $running,
                'ampel' => $ampel,
                'noResult' => $ampel === null && !$running,
                'last' => $last !== '' ? $this->translator->get('last_scan', $last) : '',
            ];
        }

        $last = null;
        if ($connection->autoscanLastTime > 0 && $connection->autoscanLastResult !== '') {
            $resultKey = in_array($connection->autoscanLastResult, self::SCAN_RESULTS, true) ? $connection->autoscanLastResult : 'failed';
            $last = $this->translator->get(
                'autoscan_last',
                $this->dates->datetime($connection->autoscanLastTime),
                $this->translator->get('autoscan_result_' . $resultKey)
            );
        }
        $planned = ChangeDetector::plannedAt($site, $now);

        return [
            'notices' => $notices,
            'rows' => $rows,
            'showVerify' => $data !== null && $connection->value('verification', 'status') !== 'verified',
            'portalUrl' => $this->link($connection->value('site', 'portal_url')),
            'summary' => $summary,
            'badge' => $data !== null ? $this->badge($site, $now) : null,
            'autoscan' => [
                'enabled' => $connection->autoscanEnabled,
                'last' => $last ?? '',
                'planned' => $planned > 0 ? $this->translator->get('autoscan_planned', $this->dates->datetime($planned)) : '',
            ],
            'keyFromEnvironment' => $site->keyIsFromEnvironment(),
            'environmentText' => $this->translator->get('env_key_disconnect', $site->environmentVariable),
        ];
    }

    /**
     * The page before a key is entered.
     *
     * @return array<string, mixed>
     */
    public function setup(SiteState $site): array
    {
        $portal = $this->settings->portalBase();
        return [
            'signupUrl' => $portal . '/typo3-website-check?' . http_build_query([
                'domain' => $site->host(),
                'utm_source' => 'typo3-extension',
                'utm_medium' => 'plugin',
                'utm_campaign' => 'settings',
            ], '', '&', PHP_QUERY_RFC3986),
            'plansUrl' => $portal . '/plans',
            'termsUrl' => $portal . '/agb',
            'privacyUrl' => $portal . '/datenschutz',
            'keyFromEnvironment' => $site->keyIsFromEnvironment(),
            'environmentText' => $this->translator->get('env_key', $site->environmentVariable),
        ];
    }

    /**
     * @return array{state: string, html: string}
     */
    private function badge(SiteState $site, int $now): array
    {
        $connection = $site->connection;
        if ($connection->value('badge', 'available') !== true) {
            return ['state' => 'unavailable', 'html' => ''];
        }
        if ($connection->value('badge', 'enabled') !== true) {
            return ['state' => 'off', 'html' => ''];
        }
        $html = $this->badgeService->html($connection, $site->isConnected(), $now);
        return ['state' => $html === '' ? 'missing' : 'ok', 'html' => $html];
    }

    private function verificationLabel(SiteState $site): string
    {
        $status = $site->connection->value('verification', 'status');
        if ($status === 'verified') {
            return $this->translator->get('proof_in_place');
        }
        if ($status === 'grace') {
            return $this->translator->get('proof_grace', $this->dates->date($site->connection->value('verification', 'grace_until')));
        }
        return $this->translator->get('proof_not_found');
    }

    /**
     * The overall result in one line.
     *
     * @param array<string, mixed> $result Part "result" of the status
     * @return array{class: string, label: string, summary: string}|null Null if there is no result yet
     */
    private function ampel(array $result): ?array
    {
        $ampel = $result['ampel'] ?? null;
        if (!is_string($ampel) || $ampel === '') {
            return null;
        }
        $high = (int)($result['findings_high'] ?? 0);
        $low = (int)($result['findings_low'] ?? 0);
        return [
            'class' => $this->ampelClass($ampel),
            'label' => $this->ampelLabel($ampel),
            'summary' => $high + $low === 0 ? $this->translator->get('no_open_findings') : $this->translator->get('findings_summary', $high, $low),
        ];
    }

    private function ampelClass(mixed $ampel): string
    {
        return is_string($ampel) && isset(self::AMPEL[$ampel]) ? $ampel : 'none';
    }

    private function ampelLabel(mixed $ampel): string
    {
        return $this->translator->get(is_string($ampel) && isset(self::AMPEL[$ampel]) ? self::AMPEL[$ampel] : 'ampel_none');
    }

    /**
     * @return array{high: bool, risk: string}
     */
    private function risk(bool $high): array
    {
        return ['high' => $high, 'risk' => $this->translator->get($high ? 'risk_high' : 'risk_note')];
    }

    /**
     * An address for a link: http or https only.
     */
    private function link(mixed $url): string
    {
        return is_string($url) && preg_match('#^https?://[^\s<>"\']+$#', $url) === 1 ? $url : '';
    }
}
