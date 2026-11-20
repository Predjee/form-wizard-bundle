<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Application\Export\SubmissionExportFilter;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;

/**
 * @internal
 * @extends ServiceEntityRepository<WizardSubmission>
 */
final class WizardSubmissionRepository extends ServiceEntityRepository implements WizardSubmissionRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WizardSubmission::class);
    }

    public function save(WizardSubmissionInterface $submission, bool $flush = true): void
    {
        if (! $submission instanceof WizardSubmission) {
            throw new \InvalidArgumentException('Expected concrete WizardSubmission entity.');
        }

        $this->getEntityManager()->persist($submission);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByUuid(string $uuid): ?WizardSubmissionInterface
    {
        /** @var WizardSubmission|null $found */
        $found = $this->find($uuid);

        return $found;
    }

    public function findOneByPaymentReference(string $paymentReference): ?WizardSubmissionInterface
    {
        /** @var WizardSubmission|null $found */
        $found = $this->findOneBy([
            'paymentReference' => $paymentReference,
        ]);

        return $found;
    }

    public function iterateByFormUuid(string $formUuid): iterable
    {
        return $this->createQueryBuilder('s')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid)
            ->orderBy('s.createdAt', 'ASC')
            ->getQuery()
            ->toIterable();
    }

    /**
     * @return iterable<WizardSubmission>
     */
    public function iterateForExport(string $formUuid, SubmissionExportFilter $filter): iterable
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid)
            ->orderBy('s.createdAt', 'ASC');

        if ($filter->from !== null) {
            $qb->andWhere('s.createdAt >= :from')->setParameter('from', $filter->from);
        }
        if ($filter->until !== null) {
            $qb->andWhere('s.createdAt < :until')->setParameter('until', $filter->until);
        }
        if ($filter->statuses !== []) {
            $qb->andWhere('s.status IN (:statuses)')
                ->setParameter('statuses', array_map(static fn (PaymentStatus $status): string => $status->value, $filter->statuses));
        }
        if ($filter->minTotalCents !== null) {
            $qb->andWhere('COALESCE(s.totalAmountCents, 0) >= :minTotal')->setParameter('minTotal', $filter->minTotalCents);
        }
        if ($filter->maxTotalCents !== null) {
            $qb->andWhere('COALESCE(s.totalAmountCents, 0) <= :maxTotal')->setParameter('maxTotal', $filter->maxTotalCents);
        }

        return $qb->getQuery()->toIterable();
    }

    /**
     * @return iterable<WizardSubmission>
     */
    public function iterateCreatedBefore(\DateTimeImmutable $before, ?string $formUuid = null): iterable
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('s.createdAt < :before')
            ->setParameter('before', $before)
            ->orderBy('s.createdAt', 'ASC');
        if ($formUuid !== null) {
            $qb->andWhere('IDENTITY(s.form) = :formUuid')->setParameter('formUuid', $formUuid);
        }

        return $qb->getQuery()->toIterable();
    }
}
