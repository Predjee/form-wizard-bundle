<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Doctrine;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Capacity\CapacityCounterInterface;
use Yiggle\Hive\Submission\Domain\Model\ItemReference;
use Yiggle\Hive\Submission\Domain\Model\Reservation;
use Yiggle\Hive\Submission\Domain\Model\ReservationState;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * @internal
 */
final readonly class DoctrineCapacityCounter implements CapacityCounterInterface
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    #[\Override]
    public function countRegistrations(string $formUuid, \DateTimeImmutable $reservedSince, ?string $excludeSubmission = null): int
    {
        return (int) $this->taken($formUuid, $reservedSince, $excludeSubmission)
            ->select('COUNT(s.uuid)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    #[\Override]
    public function takenAnswers(string $formUuid, \DateTimeImmutable $reservedSince, ?string $excludeSubmission = null): iterable
    {
        foreach ($this->taken($formUuid, $reservedSince, $excludeSubmission)->select('s.data')->getQuery()->toIterable() as $row) {
            yield \is_array($row['data'] ?? null) ? $row['data'] : [];
        }
    }

    // Locking the form row serialises everyone taking a place on that form, on every database Doctrine supports.
    #[\Override]
    public function exclusively(FormInterface $form, callable $operation): mixed
    {
        return $this->em->wrapInTransaction(function () use ($form, $operation): mixed {
            $this->em->find(Form::class, $form->getUuid(), LockMode::PESSIMISTIC_WRITE);

            return $operation();
        });
    }

    private function taken(string $formUuid, \DateTimeImmutable $reservedSince, ?string $excludeSubmission): QueryBuilder
    {
        $qb = $this->em->createQueryBuilder()
            ->from(Submission::class, 's')
            ->andWhere('IDENTITY(s.form) = :form')
            // An awaiting submission holds its place from its latest hold start (a payment attempt), or from creation.
            // A cancelled registration that was completed keeps its place until the editor gives it away.
            ->andWhere('s.status = :completed OR (s.status = :cancelled AND s.completedAt IS NOT NULL)'
                . ' OR (s.status = :awaiting AND COALESCE(s.holdStartedAt, s.createdAt) >= :since)')
            // Places given back for someone else (a failed payment, a refund) no longer count.
            ->andWhere('NOT EXISTS (SELECT r.id FROM ' . Reservation::class . ' r WHERE r.submission = s AND r.state = :released AND SUBSTRING(r.itemReference, 1, :prefixLength) = :prefix)')
            ->setParameter('form', $formUuid)
            ->setParameter('completed', SubmissionStatus::Completed->value)
            ->setParameter('cancelled', SubmissionStatus::Cancelled->value)
            ->setParameter('awaiting', SubmissionStatus::AwaitingPayment->value)
            ->setParameter('since', $reservedSince)
            ->setParameter('released', ReservationState::Released->value)
            ->setParameter('prefixLength', mb_strlen(ItemReference::formPrefix($formUuid)))
            ->setParameter('prefix', ItemReference::formPrefix($formUuid));

        if ($excludeSubmission !== null) {
            $qb->andWhere('s.uuid != :exclude')->setParameter('exclude', $excludeSubmission);
        }

        return $qb;
    }
}
