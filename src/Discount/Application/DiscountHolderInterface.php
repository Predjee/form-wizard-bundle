<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application;

/**
 * So a visitor who submits again keeps the code they hold.
 *
 * @internal
 */
interface DiscountHolderInterface
{
    /**
     * At most 36 characters.
     */
    public function id(): string;
}
