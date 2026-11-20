<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Console;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Application\Contract\WizardFileStorageInterface;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardSubmissionRepository;

/**
 * GDPR retention: deletes submissions (and their uploads) older than the retention period. Paid submissions
 * can be anonymised instead, so amount, status, date and reference stay available for the bookkeeping.
 * Run it daily from cron or the scheduler.
 */
#[AsCommand(name: 'yiggle:form-wizard:purge-submissions', description: 'Delete or anonymise submissions older than the retention period.')]
final class PurgeSubmissionsCommand extends Command
{
    private const int BATCH = 100;

    public function __construct(
        private readonly WizardSubmissionRepository $submissions,
        private readonly WizardFileStorageInterface $storage,
        private readonly EntityManagerInterface $em,
        #[Autowire(param: 'yiggle_form_wizard.retention.months')]
        private readonly ?int $defaultMonths = null,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'Retention in months (default: yiggle_form_wizard.retention.months)')
            ->addOption('form', null, InputOption::VALUE_REQUIRED, 'Only submissions of this form (UUID)')
            ->addOption('anonymize-paid', null, InputOption::VALUE_NONE, 'Keep paid or refunded submissions without their answers and files instead of deleting them')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only count what would happen');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $option = $input->getOption('older-than');
        $months = is_numeric($option) ? (int) $option : $this->defaultMonths;
        if ($months === null || $months < 1) {
            $output->writeln('<error>No retention period: pass --older-than=<months> or set yiggle_form_wizard.retention.months.</error>');

            return Command::INVALID;
        }

        $before = new \DateTimeImmutable(\sprintf('-%d months', $months));
        $form = \is_string($input->getOption('form')) ? $input->getOption('form') : null;
        $anonymizePaid = (bool) $input->getOption('anonymize-paid');
        $dryRun = (bool) $input->getOption('dry-run');

        $deleted = 0;
        $anonymized = 0;
        foreach ($this->submissions->iterateCreatedBefore($before, $form) as $submission) {
            $paid = \in_array($submission->getStatus(), [PaymentStatus::Completed, PaymentStatus::Refunded], true);
            if ($anonymizePaid && $paid) {
                if ($submission->getData() === []) {
                    continue;
                }
                ++$anonymized;
                if (! $dryRun) {
                    $this->storage->deleteSubmissionFiles($submission->getUuid());
                    $submission->setData([]);
                    $submission->setReturnUrlSigned(null);
                }
            } else {
                ++$deleted;
                if (! $dryRun) {
                    $this->storage->deleteSubmissionFiles($submission->getUuid());
                    $this->em->remove($submission);
                }
            }

            if (! $dryRun && ($deleted + $anonymized) % self::BATCH === 0) {
                $this->em->flush();
                $this->em->clear();
            }
        }

        if (! $dryRun) {
            $this->em->flush();
        }

        $output->writeln(\sprintf(
            '%s %d submission(s) and anonymised %d paid submission(s) older than %d months.',
            $dryRun ? 'Would delete' : 'Deleted',
            $deleted,
            $anonymized,
            $months,
        ));

        return Command::SUCCESS;
    }
}
