<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal
 *
 * @extends ServiceEntityRepository<SubmissionPayment>
 */
final class SubmissionPaymentRepository extends ServiceEntityRepository implements SubmissionPaymentRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SubmissionPayment::class);
    }

    #[\Override]
    public function add(SubmissionPayment $payment): void
    {
        $this->getEntityManager()->persist($payment);
    }

    #[\Override]
    public function paymentsOf(WizardSubmissionInterface $submission): array
    {
        /** @var list<SubmissionPayment> $stored */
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

        /** @var list<SubmissionPayment> $pending */
        return [...$stored, ...$pending];
    }

    #[\Override]
    public function latestOf(WizardSubmissionInterface $submission): ?SubmissionPayment
    {
        $payments = $this->paymentsOf($submission);

        return $payments === [] ? null : $payments[array_key_last($payments)];
    }

    #[\Override]
    public function findByProviderReference(string $providerReference): ?SubmissionPayment
    {
        return $this->findOneBy([
            'providerReference' => $providerReference,
        ]);
    }

    #[\Override]
    public function claimTransition(SubmissionPayment $payment, PaymentStatus $from, PaymentStatus $to): bool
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
