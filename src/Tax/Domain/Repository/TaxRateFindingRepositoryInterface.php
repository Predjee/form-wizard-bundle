<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Domain\Repository;

use Yiggle\Hive\Tax\Domain\Model\TaxRateFinding;

/**
 * @internal
 */
interface TaxRateFindingRepositoryInterface
{
    /**
     * @return list<TaxRateFinding>
     */
    public function findAll(): array;

    public function findById(int $id): ?TaxRateFinding;

    /**
     * Replaces every finding with the given ones in one transaction.
     *
     * @param list<TaxRateFinding> $findings
     */
    public function replaceAll(array $findings): void;
}
