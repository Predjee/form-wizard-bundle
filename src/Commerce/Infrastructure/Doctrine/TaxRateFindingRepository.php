<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\Hive\Commerce\Domain\Model\TaxRateFinding;
use Yiggle\Hive\Commerce\Domain\Repository\TaxRateFindingRepositoryInterface;

/**
 * @internal
 *
 * @extends ServiceEntityRepository<TaxRateFinding>
 */
final class TaxRateFindingRepository extends ServiceEntityRepository implements TaxRateFindingRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TaxRateFinding::class);
    }

    #[\Override]
    public function findAll(): array
    {
        return array_values(parent::findBy([], [
            'country' => 'ASC',
            'appliesOn' => 'ASC',
            'id' => 'ASC',
        ]));
    }

    #[\Override]
    public function findById(int $id): ?TaxRateFinding
    {
        return parent::find($id);
    }

    /**
     * A finding the check makes again keeps its row, so when it was first found stays known.
     */
    #[\Override]
    public function replaceAll(array $findings): void
    {
        $manager = $this->getEntityManager();
        $manager->wrapInTransaction(function () use ($manager, $findings): void {
            $existing = $this->findAll();
            foreach ($existing as $finding) {
                if (! array_any($findings, $finding->sameAs(...))) {
                    $manager->remove($finding);
                }
            }
            foreach ($findings as $finding) {
                if (! array_any($existing, $finding->sameAs(...))) {
                    $manager->persist($finding);
                }
            }
        });
    }
}
