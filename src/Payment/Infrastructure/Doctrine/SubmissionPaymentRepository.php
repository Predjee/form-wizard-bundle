<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\Hive\Ordering\Application\Admin\Inbox\RefundedSubmissionsInterface;
use Yiggle\Hive\Payment\Application\Admin\Inbox\ChargedBackSubmissionsInterface;
use Yiggle\Hive\Payment\Application\Export\LatestPaymentStatusesInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal
 *
 * @extends ServiceEntityRepository<SubmissionPayment>
 */
final class SubmissionPaymentRepository extends ServiceEntityRepository implements SubmissionPaymentRepositoryInterface, LatestPaymentStatusesInterface, RefundedSubmissionsInterface, ChargedBackSubmissionsInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SubmissionPayment::class);
    }

    #[\Override]
    public function add(SubmissionPaymentInterface $payment): void
    {
        $this->getEntityManager()->persist($payment);
    }

    #[\Override]
    public function paymentsOf(SubmissionInterface $submission): array
    {
        $stored = $this->createQueryBuilder('p')
            ->andWhere('p.submission = :submission')
            ->setParameter('submission', $submission->getUuid())
            ->orderBy('p.createdAt', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();

        // Attempts added in this request but not flushed yet are newer than everything stored.
        $pending = array_values(array_filter(
            $this->getEntityManager()->getUnitOfWork()->getScheduledEntityInsertions(),
            static fn (object $entity): bool => $entity instanceof SubmissionPayment && $entity->getSubmission() === $submission,
        ));

        return [...$stored, ...$pending];
    }

    #[\Override]
    public function latestOf(SubmissionInterface $submission): ?SubmissionPaymentInterface
    {
        $payments = $this->paymentsOf($submission);

        return $payments === [] ? null : $payments[array_key_last($payments)];
    }

    #[\Override]
    public function latestStatusesOf(array $submissionUuids): array
    {
        if ($submissionUuids === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('p')
            ->select('IDENTITY(p.submission) AS submission', 'p.status AS status')
            ->andWhere('p.submission IN (:submissions)')
            ->setParameter('submissions', $submissionUuids)
            ->orderBy('p.createdAt', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->getQuery()
            ->getArrayResult();

        $latest = [];
        foreach ($rows as $row) {
            $latest[$row['submission']] = $row['status'] instanceof PaymentStatus ? $row['status'] : PaymentStatus::from($row['status']);
        }

        return $latest;
    }

    #[\Override]
    public function refundedSubmissionsOf(string $formUuid): array
    {
        return $this->submissionsWithStatus($formUuid, PaymentStatus::Refunded);
    }

    #[\Override]
    public function chargedBackSubmissionsOf(string $formUuid): array
    {
        return $this->submissionsWithStatus($formUuid, PaymentStatus::ChargedBack);
    }

    /**
     * @return list<string>
     */
    private function submissionsWithStatus(string $formUuid, PaymentStatus $status): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('DISTINCT IDENTITY(p.submission) AS submission')
            ->join('p.submission', 's')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->andWhere('p.status = :status')
            ->setParameter('formUuid', $formUuid)
            ->setParameter('status', $status->value)
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'submission');
    }

    #[\Override]
    public function findByProviderReference(string $providerReference): ?SubmissionPaymentInterface
    {
        return $this->findOneBy([
            'providerReference' => $providerReference,
        ]);
    }

    #[\Override]
    public function claimTransition(SubmissionPaymentInterface $payment, PaymentStatus $from, PaymentStatus $to): bool
    {
        $changed = $this->createQueryBuilder('p')
            ->update()
            ->set('p.status', ':to')
            ->andWhere('p.id = :id')
            ->andWhere('p.status = :from')
            ->setParameter('to', $to->value)
            ->setParameter('id', $payment->getId())
            ->setParameter('from', $from->value)
            ->getQuery()
            ->execute();

        return $changed === 1;
    }

    #[\Override]
    public function countOpen(\DateTimeImmutable $createdAfter, \DateTimeImmutable $createdBefore): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.status IN (:statuses)')
            ->andWhere('p.providerReference IS NOT NULL')
            ->andWhere('p.createdAt >= :after')
            ->andWhere('p.createdAt < :before')
            ->setParameter('statuses', [PaymentStatus::Open->value, PaymentStatus::Pending->value])
            ->setParameter('after', $createdAfter)
            ->setParameter('before', $createdBefore)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
