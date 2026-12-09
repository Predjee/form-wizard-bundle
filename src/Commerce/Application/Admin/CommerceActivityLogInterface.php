<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Admin;

/**
 * Records admin changes to discount codes and series; the entries are written after the admin request is flushed.
 *
 * @internal
 */
interface CommerceActivityLogInterface
{
    public function record(CommerceActivity $activity): void;
}
