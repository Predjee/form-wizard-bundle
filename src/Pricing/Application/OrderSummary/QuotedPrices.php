<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application\OrderSummary;

use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;

/**
 * @internal
 */
final readonly class QuotedPrices
{
    /**
     * @param array<string, int> $unitMinor unit price in minor units per field, sub-field and option
     */
    public function __construct(
        public array $unitMinor,
    ) {
    }

    public static function of(ReceiptInterface $receipt): self
    {
        $unitMinor = [];
        foreach ($receipt->getLines() as $line) {
            if ($line->sourceField === null || $line->isDiscount()) {
                continue;
            }
            $unitMinor[implode('|', [$line->sourceField, $line->sourceKey ?? '', $line->sourceOption ?? ''])] = $line->unitPriceMinor();
        }

        return new self($unitMinor);
    }

    /**
     * Choosing another option is not a price change.
     */
    public function changedSince(self $earlier): bool
    {
        return array_any(array_intersect_key($this->unitMinor, $earlier->unitMinor), fn (int $cents, $source): bool => $earlier->unitMinor[$source] !== $cents);
    }
}
