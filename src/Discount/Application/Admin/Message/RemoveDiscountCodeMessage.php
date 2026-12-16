<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application\Admin\Message;

/**
 * @internal
 */
final readonly class RemoveDiscountCodeMessage
{
    public function __construct(
        public string $uuid,
    ) {
    }
}
