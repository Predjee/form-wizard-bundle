<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application\Admin\Message;

/**
 * The handler returns the new series.
 *
 * @internal
 */
final readonly class CreateDiscountCodeSeriesMessage
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public array $data,
    ) {
    }
}
