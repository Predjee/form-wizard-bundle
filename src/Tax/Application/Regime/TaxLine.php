<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime;

use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * The amount is in minor units, with or without the tax in it.
 *
 * @api
 */
final readonly class TaxLine
{
    public function __construct(
        public string $key,
        public TaxCategory $category,
        public SupplyKind $supplyKind,
        public int $amountMinor,
        public bool $amountIncludesTax,
    ) {
        if ($key === '') {
            throw new \InvalidArgumentException('A tax line needs a key.');
        }
    }
}
