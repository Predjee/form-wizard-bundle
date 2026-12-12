<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin;

/**
 * Records admin changes to the shop settings and refunds; the entries are written after the admin request is flushed.
 *
 * @internal
 */
interface OrderingActivityLogInterface
{
    public function record(OrderingActivity $activity): void;
}
