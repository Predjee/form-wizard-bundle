<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeSeriesRepositoryInterface;

/**
 * @internal
 *
 * @extends ServiceEntityRepository<DiscountCodeSeries>
 */
final class DiscountCodeSeriesRepository extends ServiceEntityRepository implements DiscountCodeSeriesRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DiscountCodeSeries::class);
    }

    #[\Override]
    public function add(DiscountCodeSeries $series): void
    {
        $this->getEntityManager()->persist($series);
    }

    #[\Override]
    public function remove(DiscountCodeSeries $series): void
    {
        $this->getEntityManager()->remove($series);
    }

    #[\Override]
    public function findByUuid(string $uuid): ?DiscountCodeSeries
    {
        return $this->find($uuid);
    }

    #[\Override]
    public function findPage(int $page, int $limit, ?string $search, array $deniedForms = []): array
    {
        $qb = $this->createQueryBuilder('s');
        if ($search !== null && $search !== '') {
            $qb->andWhere('LOWER(s.name) LIKE :search')->setParameter('search', '%' . addcslashes(mb_strtolower($search), '%_\\') . '%');
        }
        FormsColumnFilter::exclude($qb, 's.forms', $deniedForms);

        $total = (int) (clone $qb)->select('COUNT(s.uuid)')->getQuery()->getSingleScalarResult();

        /** @var list<DiscountCodeSeries> $items */
        $items = $qb->orderBy('s.createdAt', 'DESC')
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
