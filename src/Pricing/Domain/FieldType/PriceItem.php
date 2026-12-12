<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Domain\FieldType;

use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * One priced item of an answer: what the customer ordered, how many and at which unit price from the field's
 * settings. `optionValue` names the chosen option, null when the field has no options. A tax category, set for an
 * option from an option source, overrides the field's VAT setting; so does its supply kind the form's.
 *
 * @api
 * @experimental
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
