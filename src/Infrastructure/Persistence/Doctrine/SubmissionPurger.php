<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Application\Contract\WizardFileStorageInterface;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardFormRepository;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardSubmissionRepository;

/**
 * Deletes submissions after their retention period, or keeps paid ones without answers and files.
 *
 * @internal
 */
final readonly class SubmissionPurger
{
    private const int BATCH = 100;

    public function __construct(
        private WizardSubmissionRepository $submissions,
        private WizardFormRepository $forms,
        private WizardFileStorageInterface $storage,
        private EntityManagerInterface $em,
        #[Autowire(param: 'yiggle_form_wizard.retention.months')]
        private ?int $defaultMonths = null,
    ) {
    }

    /**
     * Every form by its own retention period: null follows the bundle default, 0 keeps submissions forever.
     *
     * @return array{deleted: int, anonymized: int}
     */
    public function purgeExpired(bool $anonymizePaid, bool $dryRun = false): array
    {
        $total = [
            'deleted' => 0,
            'anonymized' => 0,
        ];
        foreach ($this->forms->findAll() as $form) {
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
                    $submission->setInternalNote(null);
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

        return [
            'deleted' => $deleted,
            'anonymized' => $anonymized,
        ];
    }
}
