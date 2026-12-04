<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Repository;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;

/**
 * @internal
 */
interface DiscountCodeSeriesRepositoryInterface
{
    /**
     * Registers a new series without writing it; the caller flushes.
     */
    public function add(DiscountCodeSeries $series): void;

    /**
     * Marks the series for removal without writing; the caller flushes. Its codes go with it.
     */
    public function remove(DiscountCodeSeries $series): void;

    public function findByUuid(string $uuid): ?DiscountCodeSeries;

    /**
     * Newest first; `$search` matches part of the name. Series limited to one of `$deniedForms` are left out.
     *
     * @param list<string> $deniedForms
     * @return array{items: list<DiscountCodeSeries>, total: int}
     */
    public function findPage(int $page, int $limit, ?string $search, array $deniedForms = []): array;
}
