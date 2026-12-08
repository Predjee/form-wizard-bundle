<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Admin;

use Yiggle\Hive\Commerce\Domain\Model\DiscountCode;
use Yiggle\Hive\Commerce\Domain\Model\DiscountCodeSeries;

/**
 * @internal The admin list of discounts: single codes and code series together, newest first. The codes of a series
 *           never appear on their own; a search for one of them finds its series.
 */
interface DiscountListQueryInterface
{
    /**
     * @param list<string> $deniedForms leaves out discounts limited to one of these forms
     *
     * @return array{items: list<DiscountCode|DiscountCodeSeries>, total: int}
     */
    public function findPage(int $page, int $limit, ?string $search, array $deniedForms = []): array;

    public function find(string $uuid): DiscountCode|DiscountCodeSeries|null;
}
