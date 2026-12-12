<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application\Admin;

/**
 * @internal
 */
enum DiscountActivityType: string
{
    case DiscountCodeRemoved = 'discount_code_removed';
    case DiscountCodeSeriesRemoved = 'discount_code_series_removed';
}
