<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Domain\Repository;

use Yiggle\Hive\Discount\Domain\Model\DiscountCodeSeries;

/**
 * @internal
 */
interface DiscountCodeSeriesRepositoryInterface
{
    /**
     * The caller flushes.
     */
    public function add(DiscountCodeSeries $series): void;

    /**
     * The caller flushes; its codes go with it.
     */
    public function remove(DiscountCodeSeries $series): void;

    public function findByUuid(string $uuid): ?DiscountCodeSeries;

    /**
     * Newest first; series limited to one of `$deniedForms` are left out.
     *
     * @param list<string> $deniedForms
     * @return array{items: list<DiscountCodeSeries>, total: int}
     */
    public function findPage(int $page, int $limit, ?string $search, array $deniedForms = []): array;
}
