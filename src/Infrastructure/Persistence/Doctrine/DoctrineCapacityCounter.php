<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Yiggle\FormWizardBundle\Application\Contract\CapacityCounterInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Submission\SubmissionStatus;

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
    public function countTaken(string $formUuid, \DateTimeImmutable $reservedSince, ?string $excludeSubmission = null): int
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
    public function exclusively(WizardFormInterface $form, callable $operation): mixed
    {
        return $this->em->wrapInTransaction(function () use ($form, $operation): mixed {
            $this->em->find(WizardForm::class, $form->getUuid(), LockMode::PESSIMISTIC_WRITE);

            return $operation();
        });
    }

    private function taken(string $formUuid, \DateTimeImmutable $reservedSince, ?string $excludeSubmission): QueryBuilder
    {
        $qb = $this->em->createQueryBuilder()
            ->from(WizardSubmission::class, 's')
            ->andWhere('IDENTITY(s.form) = :form')
            // An awaiting submission holds its place from its latest payment start, or from creation before any payment.
            ->andWhere(\sprintf(
                's.status = :completed OR (s.status = :awaiting AND ('
                . 'EXISTS (SELECT p.id FROM %1$s p WHERE p.submission = s AND p.startedAt >= :since)'
                . ' OR (s.createdAt >= :since AND NOT EXISTS (SELECT p2.id FROM %1$s p2 WHERE p2.submission = s AND p2.startedAt IS NOT NULL))))',
                SubmissionPayment::class,
            ))
            ->setParameter('form', $formUuid)
            ->setParameter('completed', SubmissionStatus::Completed->value)
            ->setParameter('awaiting', SubmissionStatus::AwaitingPayment->value)
            ->setParameter('since', $reservedSince);

        if ($excludeSubmission !== null) {
            $qb->andWhere('s.uuid != :exclude')->setParameter('exclude', $excludeSubmission);
        }

        return $qb;
    }
}
