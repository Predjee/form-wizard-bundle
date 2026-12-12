<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application\Admin;

/**
 * @internal
 */
interface DiscountActivityLogInterface
{
    public function record(DiscountActivity $activity): void;
}
