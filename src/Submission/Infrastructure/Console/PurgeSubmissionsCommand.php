<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\SubmissionPurger;

/**
 * GDPR retention: deletes submissions (and their uploads) older than the retention period. Paid submissions
 * can be anonymised instead, so amount, status, date and reference stay available for the bookkeeping.
 * Run it daily from cron or the scheduler.
 *
 * @internal
 */
#[AsCommand(
    name: 'yiggle:form-wizard:purge',
    description: 'Delete or anonymise submissions older than their retention period.',
    aliases: ['yiggle:form-wizard:purge-submissions'],
)]
final class PurgeSubmissionsCommand extends Command
{
    public function __construct(
        private readonly SubmissionPurger $purger,
        #[Autowire(param: 'yiggle_form_wizard.retention.anonymize_paid')]
        private readonly bool $anonymizePaidByDefault = false,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'Retention in months for all forms; without it every form uses its own retention period')
            ->addOption('form', null, InputOption::VALUE_REQUIRED, 'Only submissions of this form (UUID), requires --older-than')
            ->addOption('anonymize-paid', null, InputOption::VALUE_NONE, 'Keep paid or refunded submissions without their answers and files instead of deleting them (default: yiggle_form_wizard.retention.anonymize_paid)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only count what would happen');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $option = $input->getOption('older-than');
        $form = \is_string($input->getOption('form')) ? $input->getOption('form') : null;
        $anonymizePaid = $this->anonymizePaidByDefault || (bool) $input->getOption('anonymize-paid');
        $dryRun = (bool) $input->getOption('dry-run');

        if ($option === null && $form !== null) {
            $output->writeln('<error>--form needs --older-than=<months>.</error>');

            return Command::INVALID;
        }

        if ($option !== null) {
            if (! is_numeric($option) || (int) $option < 1) {
                $output->writeln('<error>--older-than must be a number of months of at least 1.</error>');

                return Command::INVALID;
            }
            $months = (int) $option;
            $result = $this->purger->purgeBefore(new \DateTimeImmutable(\sprintf('-%d months', $months)), $form, $anonymizePaid, $dryRun);
            $period = \sprintf('older than %d months', $months);
        } else {
            $result = $this->purger->purgeExpired($anonymizePaid, $dryRun);
            $period = 'past the retention period of their form';
        }

        $output->writeln(\sprintf(
            '%s %d submission(s) and anonymised %d paid submission(s) %s.',
            $dryRun ? 'Would delete' : 'Deleted',
            $result['deleted'],
            $result['anonymized'],
            $period,
        ));

        return Command::SUCCESS;
    }
}
