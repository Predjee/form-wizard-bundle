<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime;

use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * One price of a sale: what is sold, its tax category and the amount in minor units, with or without the tax in it.
 *
 * @api
 * @experimental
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
