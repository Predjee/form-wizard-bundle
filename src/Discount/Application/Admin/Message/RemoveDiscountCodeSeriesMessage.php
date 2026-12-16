<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application\Admin\Message;

/**
 * Submissions keep the discount they were given.
 *
 * @internal
 */
final readonly class RemoveDiscountCodeSeriesMessage
{
    public function __construct(
        public string $uuid,
    ) {
    }
}
