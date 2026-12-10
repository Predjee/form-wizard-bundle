<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\Hive\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\Hive\Submission\Application\Retention\SubmissionRecordHoldInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Upload\Application\Storage\WizardFileStorageInterface;

/**
 * Deletes submissions after their retention period or on request, or keeps paid and held ones without answers and
 * files.
 *
 * @internal
 */
final readonly class SubmissionPurger
{
    private const int BATCH = 100;

    public function __construct(
        private WizardSubmissionRepository $submissions,
        private WizardFormRepositoryInterface $forms,
        private WizardFileStorageInterface $storage,
        private EntityManagerInterface $em,
        #[Autowire(param: 'yiggle_hive.retention.months')]
        private ?int $defaultMonths = null,
        /**
         * @var iterable<SubmissionRecordHoldInterface>
         */
        #[AutowireIterator(SubmissionRecordHoldInterface::TAG)]
        private iterable $holds = [],
    ) {
    }

    /**
     * Every form by its own retention period: null follows the bundle default, 0 keeps submissions forever.
     * Trashed forms too: their submissions stay until the trash item is removed, and retention still applies.
     *
     * @return array{deleted: int, anonymized: int}
     */
    public function purgeExpired(bool $anonymizePaid, bool $dryRun = false): array
    {
        $total = [
            'deleted' => 0,
            'anonymized' => 0,
        ];
        foreach ($this->forms->findAllIncludingTrashed() as $form) {
            $months = $form->getRetentionMonths() ?? $this->defaultMonths;
            if ($months === null || $months < 1) {
                continue;
            }
            $result = $this->purgeBefore(new \DateTimeImmutable(\sprintf('-%d months', $months)), $form->getUuid(), $anonymizePaid, $dryRun);
            $total['deleted'] += $result['deleted'];
            $total['anonymized'] += $result['anonymized'];
        }

        return $total;
    }

    /**
     * @return array{deleted: int, anonymized: int}
     */
    public function purgeBefore(\DateTimeImmutable $before, ?string $formUuid, bool $anonymizePaid, bool $dryRun = false): array
    {
        $deleted = 0;
        $anonymized = 0;
        foreach ($this->submissions->iterateCreatedBefore($before, $formUuid) as $submission) {
            $paid = $submission->getStatus() === SubmissionStatus::Completed;
            if (($anonymizePaid && $paid) || $this->isHeld($submission)) {
                if ($submission->getData() === []) {
                    continue;
                }
                ++$anonymized;
                if (! $dryRun) {
                    $this->anonymize($submission);
                }
            } else {
                ++$deleted;
                if (! $dryRun) {
                    // The files go once the flush succeeded (RemoveSubmissionFilesListener).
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

        return [
            'deleted' => $deleted,
            'anonymized' => $anonymized,
        ];
    }

    /**
     * Erases one submission on a person's request: deleted, or kept as a record without answers and files while a
     * record hold (such as an invoice the law requires to keep) applies.
     *
     * @return bool true when deleted, false when kept as a record
     */
    public function erase(WizardSubmissionInterface $submission): bool
    {
        if ($this->isHeld($submission)) {
            $this->anonymize($submission);

            return false;
        }
        $this->em->remove($submission);

        return true;
    }

    private function anonymize(WizardSubmissionInterface $submission): void
    {
        $this->storage->deleteSubmissionFiles($submission->getUuid());
        $submission->setData([]);
        $submission->setReturnUrl(null);
        $submission->setInternalNote(null);
    }

    private function isHeld(WizardSubmissionInterface $submission): bool
    {
        foreach ($this->holds as $hold) {
            if ($hold->holds($submission)) {
                return true;
            }
        }

        return false;
    }
}
