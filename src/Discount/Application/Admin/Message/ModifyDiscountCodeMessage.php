<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application\Admin\Message;

/**
 * The handler returns the code.
 *
 * @internal
 */
final readonly class ModifyDiscountCodeMessage
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public string $uuid,
        public array $data,
    ) {
    }
}
