<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application;

/**
 * @internal
 */
final readonly class PriceGroup
{
    public function __construct(
        public string $key,
        public string $title,
    ) {
    }
}
