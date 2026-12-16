<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Domain\FieldType;

use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * `optionValue` is null when the field has no options. An option source's tax category and supply kind override the
 * field's.
 *
 * @api
 */
final readonly class PriceItem
{
    public function __construct(
        public int $quantity,
        public int $unitMinor,
        public ?string $optionValue = null,
        public ?string $description = null,
        public ?TaxCategory $taxCategory = null,
        public ?SupplyKind $supplyKind = null,
    ) {
        if ($quantity < 1 || $unitMinor < 0) {
            throw new \InvalidArgumentException('A price item needs a positive quantity and a unit price of at least zero.');
        }
    }

    public function totalMinor(): int
    {
        return $this->quantity * $this->unitMinor;
    }
}
