<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;

/**
 * @internal
 *
 * @extends ServiceEntityRepository<DiscountCode>
 */
final class DiscountCodeRepository extends ServiceEntityRepository implements DiscountCodeRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DiscountCode::class);
    }

    #[\Override]
    public function save(DiscountCode $code): void
    {
        $this->getEntityManager()->persist($code);
        $this->getEntityManager()->flush();
    }

    #[\Override]
    public function remove(DiscountCode $code): void
    {
        $this->getEntityManager()->remove($code);
        $this->getEntityManager()->flush();
    }

    #[\Override]
    public function findByUuid(string $uuid): ?DiscountCode
    {
        return $this->find($uuid);
    }

    #[\Override]
    public function findByCode(string $code): ?DiscountCode
    {
        $code = DiscountCode::normalize($code);

        return $code === '' ? null : $this->findOneBy([
            'code' => $code,
        ]);
    }

    // One UPDATE with the limit in its WHERE clause, so two payments at the same moment cannot both take the last use.
    #[\Override]
    public function recordUse(string $code): bool
    {
        $updated = $this->getEntityManager()->createQueryBuilder()
            ->update(DiscountCode::class, 'd')
            ->set('d.uses', 'd.uses + 1')
            ->where('d.code = :code')
            ->andWhere('d.maxUses IS NULL OR d.uses < d.maxUses')
            ->setParameter('code', DiscountCode::normalize($code))
            ->getQuery()
            ->execute();

        return $updated === 1;
    }

    #[\Override]
    public function findPage(int $page, int $limit, ?string $search): array
    {
        $qb = $this->createQueryBuilder('d');
        if ($search !== null && $search !== '') {
            $qb->andWhere('d.code LIKE :search')->setParameter('search', '%' . addcslashes(DiscountCode::normalize($search), '%_\\') . '%');
        }

        $total = (int) (clone $qb)->select('COUNT(d.uuid)')->getQuery()->getSingleScalarResult();

        /** @var list<DiscountCode> $items */
        $items = $qb->orderBy('d.createdAt', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return [
            'items' => $items,
            'total' => $total,
        ];
    }
}
