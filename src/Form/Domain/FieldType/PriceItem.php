<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\FieldType;

use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;

/**
 * One priced item of an answer: what the customer ordered, how many and at which unit price from the field's
 * settings. `optionValue` names the chosen option, null when the field has no options. A tax category, set for an
 * option from an option source, overrides the field's VAT setting.
 *
 * @api
 */
final readonly class PriceItem
{
    public function __construct(
        public int $quantity,
        public int $unitCents,
        public ?string $optionValue = null,
        public ?string $description = null,
        public ?TaxCategory $taxCategory = null,
    ) {
        if ($quantity < 1 || $unitCents < 0) {
            throw new \InvalidArgumentException('A price item needs a positive quantity and a unit price of at least zero.');
        }
    }

    public function totalCents(): int
    {
        return $this->quantity * $this->unitCents;
    }
}
