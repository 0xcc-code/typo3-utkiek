<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Registry;
use Utkiek\Utkiek\Service\ChangeDetector;
use Utkiek\Utkiek\Service\SiteRegistry;
use Utkiek\Utkiek\Service\StatusService;

/**
 * utkiek:refresh: fetches status, findings and the image of the badge for
 * all connected websites and looks for changes to the installation. Meant
 * for the scheduler ("Execute console commands") or a cron job; the
 * extension works without it, but the badge is then only renewed when
 * someone opens the backend module.
 */
final class RefreshCommand extends Command
{
    public const REGISTRY_NAMESPACE = 'utkiek';
    public const REGISTRY_LAST_RUN = 'lastCommandRun';

    public function __construct(
        private readonly SiteRegistry $siteRegistry,
        private readonly StatusService $statusService,
        private readonly ChangeDetector $changeDetector,
        private readonly Registry $registry,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setDescription('Fetches status, findings and badge from Utkiek for all connected websites.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $failed = false;
        foreach ($this->siteRegistry->all() as $site) {
            if (!$site->isConnected()) {
                continue;
            }
            if ($site->url === '') {
                $output->writeln(sprintf('%s: skipped, the base of the website has no domain', $site->identifier));
                continue;
            }
            $error = $this->statusService->refresh($site);
            $output->writeln(sprintf('%s: %s', $site->identifier, $error === '' ? 'ok' : $error));
            if ($error === '') {
                $change = $this->changeDetector->check($site);
                if ($change !== '') {
                    $output->writeln(sprintf('%s: scan after a change requested: %s', $site->identifier, $change));
                }
            } elseif ($error === StatusService::ERROR_UNREACHABLE || $error === StatusService::ERROR_FAILED) {
                $failed = true;
            }
        }
        $this->registry->set(self::REGISTRY_NAMESPACE, self::REGISTRY_LAST_RUN, time());
        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
