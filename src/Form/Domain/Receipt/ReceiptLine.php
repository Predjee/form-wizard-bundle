<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Receipt;

use Symfony\Component\Validator\Constraints as Assert;
use Yiggle\FormWizardBundle\Form\Domain\Vat\VatPart;

/**
 * One line of a receipt. Besides what the customer sees, it carries what an order line stores: the quantity, the unit
 * price as entered (with or without VAT), and where the price came from (field uuid, the sub-field path inside a
 * repeatable group, the chosen option or the discount code) and the item it reserves.
 *
 * @internal
 */
final readonly class ReceiptLine
{
    public function __construct(
        #[Assert\NotBlank]
        public string $label,
        #[Assert\NotNull]
        public int $amountCents,
        public ?string $description = null,
        public ?string $groupKey = null,
        public ?string $groupTitle = null,
        public ?string $itemTitle = null,
        /**
         * VAT in this line per rate; empty when no rate is configured.
         *
         * @var list<VatPart>
         */
        public array $vatParts = [],
        public int $quantity = 1,
        public ?int $unitCents = null,
        public bool $unitIncludesVat = true,
        public ?string $sourceField = null,
        public ?string $sourceKey = null,
        public ?string $sourceOption = null,
        public ?string $discountCode = null,
        public ?string $itemReference = null,
    ) {
    }

    /**
     * The unit price as entered; a line without one is a single item at its amount.
     */
    public function unitPriceCents(): int
    {
        return $this->unitCents ?? $this->amountCents;
    }

    public function isDiscount(): bool
    {
        return $this->discountCode !== null;
    }

    public function getPriceCents(): int
    {
        return $this->amountCents;
    }
}
