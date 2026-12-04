<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\OrderSummary;

use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;

/**
 * The unit prices a visitor was shown, per price source, so a later render can tell them a price changed.
 *
 * @internal
 */
final readonly class QuotedPrices
{
    /**
     * @param array<string, int> $unitCents unit price in cents per field, sub-field and option
     */
    public function __construct(
        public array $unitCents,
    ) {
    }

    public static function of(WizardReceiptInterface $receipt): self
    {
        $unitCents = [];
        foreach ($receipt->getLines() as $line) {
            if ($line->sourceField === null || $line->isDiscount()) {
                continue;
            }
            $unitCents[implode('|', [$line->sourceField, $line->sourceKey ?? '', $line->sourceOption ?? ''])] = $line->unitPriceCents();
        }

        return new self($unitCents);
    }

    /**
     * Only prices quoted both times count: choosing another option is not a price change.
     */
    public function changedSince(self $earlier): bool
    {
        return array_any(array_intersect_key($this->unitCents, $earlier->unitCents), fn (int $cents, $source): bool => $earlier->unitCents[$source] !== $cents);
    }
}
