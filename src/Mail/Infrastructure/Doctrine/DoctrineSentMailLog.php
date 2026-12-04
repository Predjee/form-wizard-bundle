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
    private const string DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    #[\Override]
    public function claim(WizardSubmissionInterface $submission, string $type): bool
    {
        $now = $this->clock->now();
        try {
            $this->entityManager->getConnection()->insert($this->table(), [
                'submission_uuid' => $submission->getUuid(),
                'type' => $type,
                'claimed_at' => $now->format(self::DATE_FORMAT),
            ]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return $this->takeOverStaleClaim($submission, $type, $now);
        }
    }

    #[\Override]
    public function markSent(WizardSubmissionInterface $submission, string $type): void
    {
        $this->entityManager->getConnection()->update($this->table(), [
            'sent_at' => $this->clock->now()->format(self::DATE_FORMAT),
        ], [
            'submission_uuid' => $submission->getUuid(),
            'type' => $type,
        ]);
    }

    #[\Override]
    public function release(WizardSubmissionInterface $submission, string $type): void
    {
        $this->entityManager->getConnection()->delete($this->table(), [
            'submission_uuid' => $submission->getUuid(),
            'type' => $type,
            'sent_at' => null,
        ]);
    }

    // One conditional update, so of two workers retrying the same stale claim only one gets an affected row.
    private function takeOverStaleClaim(WizardSubmissionInterface $submission, string $type, \DateTimeImmutable $now): bool
    {
        $staleBefore = $now->modify(\sprintf('-%d minutes', self::STALE_CLAIM_MINUTES));

        return $this->entityManager->getConnection()->createQueryBuilder()
            ->update($this->table())
            ->set('claimed_at', ':now')
            ->where('submission_uuid = :submission')
            ->andWhere('type = :type')
            ->andWhere('sent_at IS NULL')
            ->andWhere('claimed_at < :staleBefore')
            ->setParameter('now', $now->format(self::DATE_FORMAT))
            ->setParameter('submission', $submission->getUuid())
            ->setParameter('type', $type)
            ->setParameter('staleBefore', $staleBefore->format(self::DATE_FORMAT))
            ->executeStatement() === 1;
    }

    private function table(): string
    {
        return $this->entityManager->getClassMetadata(SentMail::class)->getTableName();
    }
}
