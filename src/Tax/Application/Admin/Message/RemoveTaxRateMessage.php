<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Admin\Message;

/**
 * @internal
 */
final readonly class RemoveTaxRateMessage
{
    public function __construct(
        public int $id,
    ) {
    }
}
