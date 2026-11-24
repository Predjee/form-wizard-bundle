<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityCounterInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;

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
            // An awaiting submission holds its place from its latest hold start (a payment attempt), or from creation.
            ->andWhere('s.status = :completed OR (s.status = :awaiting AND COALESCE(s.holdStartedAt, s.createdAt) >= :since)')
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
