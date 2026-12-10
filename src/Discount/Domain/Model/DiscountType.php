<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Domain\Model;

/**
 * @internal
 */
enum DiscountType: string
{
    case Percentage = 'percentage';
    case Fixed = 'fixed';
}
