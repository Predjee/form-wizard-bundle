<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application;

/**
 * A repeatable group as the receipt shows it: the key its lines are grouped under and the title above them.
 *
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
