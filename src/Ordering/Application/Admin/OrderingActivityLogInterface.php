<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin;

/**
 * Written after the admin request is flushed.
 *
 * @internal
 */
interface OrderingActivityLogInterface
{
    public function record(OrderingActivity $activity): void;
}
