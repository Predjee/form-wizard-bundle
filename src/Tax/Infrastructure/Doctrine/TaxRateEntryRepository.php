<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\Hive\Tax\Domain\Model\TaxRateEntry;
use Yiggle\Hive\Tax\Domain\Repository\TaxRateEntryRepositoryInterface;

/**
 * @internal
 *
 * @extends ServiceEntityRepository<TaxRateEntry>
 */
final class TaxRateEntryRepository extends ServiceEntityRepository implements TaxRateEntryRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TaxRateEntry::class);
    }

    #[\Override]
    public function add(TaxRateEntry $entry): void
    {
        $this->getEntityManager()->persist($entry);
    }

    #[\Override]
    public function findById(int $id): ?TaxRateEntry
    {
        return parent::find($id);
    }

    #[\Override]
    public function remove(TaxRateEntry $entry): void
    {
        $this->getEntityManager()->remove($entry);
    }

    #[\Override]
    public function findAll(): array
    {
        return array_values(parent::findBy([], [
            'validFrom' => 'ASC',
            'id' => 'ASC',
        ]));
    }
}
