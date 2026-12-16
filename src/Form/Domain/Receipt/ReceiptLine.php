<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Receipt;

use Symfony\Component\Validator\Constraints as Assert;
use Yiggle\Hive\Form\Domain\Vat\VatPart;

/**
 * Besides what the customer sees, it carries what an order line stores: the unit price as entered (with or without
 * VAT), where the price came from, and the item it reserves.
 *
 * @internal
 */
final readonly class ReceiptLine
{
    public function __construct(
        #[Assert\NotBlank]
        public string $label,
        #[Assert\NotNull]
        public int $amountMinor,
        public ?string $description = null,
        public ?string $groupKey = null,
        public ?string $groupTitle = null,
        public ?string $itemTitle = null,
        /**
         * Empty when no rate is configured.
         *
         * @var list<VatPart>
         */
        public array $vatParts = [],
        public int $quantity = 1,
        public ?int $unitMinor = null,
        public bool $unitIncludesVat = true,
        public ?string $sourceField = null,
        public ?string $sourceKey = null,
        public ?string $sourceOption = null,
        public ?string $discountCode = null,
        public ?string $itemReference = null,
    ) {
    }

    /**
     * A line without one is a single item at its amount.
     */
    public function unitPriceMinor(): int
    {
        return $this->unitMinor ?? $this->amountMinor;
    }

    public function isDiscount(): bool
    {
        return $this->discountCode !== null;
    }

    public function getPriceMinor(): int
    {
        return $this->amountMinor;
    }
}
