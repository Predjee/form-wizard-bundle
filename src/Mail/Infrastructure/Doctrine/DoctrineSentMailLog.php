<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Doctrine;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Yiggle\FormWizardBundle\Mail\Application\Port\SentMailLogInterface;
use Yiggle\FormWizardBundle\Mail\Domain\Model\SentMail;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal Writes through DBAL so a duplicate does not close the entity manager of a long-running worker.
 */
final readonly class DoctrineSentMailLog implements SentMailLogInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    public function claim(WizardSubmissionInterface $submission, string $type): bool
    {
        try {
            $this->entityManager->getConnection()->insert($this->table(), [
                'submission_uuid' => $submission->getUuid(),
                'type' => $type,
                'sent_at' => $this->clock->now()->format('Y-m-d H:i:s'),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function release(WizardSubmissionInterface $submission, string $type): void
    {
        $this->entityManager->getConnection()->delete($this->table(), [
            'submission_uuid' => $submission->getUuid(),
            'type' => $type,
        ]);
    }

    private function table(): string
    {
        return $this->entityManager->getClassMetadata(SentMail::class)->getTableName();
    }
}
