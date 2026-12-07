<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Yiggle\Hive\Shared\Application\Check\CheckStatus;
use Yiggle\Hive\Shared\Infrastructure\Install\HostInstaller;

/**
 * @internal
 */
#[AsCommand(
    name: 'yiggle:hive:install',
    description: 'Import the routes and register the Stimulus controllers in the host, without Symfony Flex.',
    help: <<<'HELP'
        Writes <info>config/routes/yiggle_hive.yaml</info> unless the routes are already imported, and registers the
        bundle's Stimulus controllers in <info>assets/controllers.json</info>. Safe to run again: it never overwrites
        what the host has and reports what it changed.

          <info>php %command.full_name%</info>
        HELP,
)]
final class InstallCommand extends Command
{
    public function __construct(
        private readonly HostInstaller $installer,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Yiggle Hive install');

        $results = [$this->installer->routes(install: true), $this->installer->controllers(install: true)];
        $failed = false;
        foreach ($results as $result) {
            $failed = $failed || $result->status === CheckStatus::Error;
            $badge = match ($result->status) {
                CheckStatus::Error => '<error>FAIL</error>',
                CheckStatus::Warning => '<comment>WARN</comment>',
                default => '<info>OK</info>',
            };
            $io->writeln(\sprintf(' %s <info>%s</info>: %s', $badge, $result->label, $result->message));
        }

        $io->section('Next steps');
        $io->listing([
            'Set YIGGLE_HIVE_DEFAULT_FROM_EMAIL (and YIGGLE_HIVE_MOLLIE_API_KEY for Mollie) in .env.local',
            'Run bin/console doctrine:migrations:migrate',
            'Add the admin package to assets/admin and run bin/adminconsole sulu:admin:update-build',
            'Route the background messages to an async transport and run a consumer',
            'Run bin/console yiggle:form-wizard:check',
        ]);

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
