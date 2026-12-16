<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Admin\Message;

/**
 * @internal
 */
final readonly class AddTaxRateMessage
{
    /**
     * @param array<string, mixed> $data `category`, `rate` as a percentage and `validFrom` as Y-m-d
     */
    public function __construct(
        public array $data,
        public ?int $userId = null,
    ) {
    }
}
