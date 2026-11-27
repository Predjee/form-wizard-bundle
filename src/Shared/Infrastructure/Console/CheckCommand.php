<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Infrastructure\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\FormWizardBundle\Shared\Application\Check\CheckResult;
use Yiggle\FormWizardBundle\Shared\Application\Check\CheckStatus;
use Yiggle\FormWizardBundle\Shared\Application\Check\SetupCheckInterface;

/**
 * @internal
 */
#[AsCommand(
    name: 'yiggle:form-wizard:check',
    description: 'Check the host setup: migrations, Messenger, admin build, uploads, mailer and Commerce.',
    help: <<<'HELP'
        Runs every setup check and exits non-zero when one fails, so deploy and CI scripts can stop on it.

          <info>php %command.full_name%</info>            fails on errors
          <info>php %command.full_name% --strict</info>   fails on warnings too
        HELP,
)]
final class CheckCommand extends Command
{
    /**
     * @param iterable<SetupCheckInterface> $checks
     */
    public function __construct(
        #[AutowireIterator(SetupCheckInterface::TAG)]
        private readonly iterable $checks,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addOption('strict', null, InputOption::VALUE_NONE, 'Treat warnings as failures.');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $strict = (bool) $input->getOption('strict');

        $failed = 0;
        $warnings = 0;
        $rows = [];
        foreach ($this->checks as $check) {
            foreach ($check->check() as $result) {
                $failed += $result->status->fails($strict) ? 1 : 0;
                $warnings += $result->status === CheckStatus::Warning ? 1 : 0;
                $rows[] = [self::badge($result), $result->label, $result->message];
            }
        }

        $io->title('Yiggle Form Wizard setup check');
        $io->table(['', 'Check', 'Result'], $rows);

        if ($failed > 0) {
            $io->error(\sprintf('%d check(s) failed.', $failed));

            return Command::FAILURE;
        }

        if ($warnings > 0) {
            $io->warning(\sprintf('All checks passed with %d warning(s).', $warnings));

            return Command::SUCCESS;
        }

        $io->success('All checks passed.');

        return Command::SUCCESS;
    }

    private static function badge(CheckResult $result): string
    {
        return match ($result->status) {
            CheckStatus::Ok => '<info>OK</info>',
            CheckStatus::Skipped => '<comment>SKIP</comment>',
            CheckStatus::Warning => '<comment>WARN</comment>',
            CheckStatus::Error => '<error>FAIL</error>',
        };
    }
}
