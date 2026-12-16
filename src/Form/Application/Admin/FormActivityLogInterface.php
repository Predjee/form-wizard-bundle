<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

/**
 * Written after the admin request is flushed.
 *
 * @internal
 */
interface FormActivityLogInterface
{
    public function record(FormActivity $activity): void;
}
