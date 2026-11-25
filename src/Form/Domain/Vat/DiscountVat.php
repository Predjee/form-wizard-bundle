<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Vat;

use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine;

/**
 * A discount lowers every VAT rate in proportion to its share of the total; the last rate takes the rounding rest.
 *
 * @internal
 */
final class DiscountVat
{
    /**
     * @param list<ReceiptLine> $lines the receipt lines the discount applies to
     * @return list<VatPart> negative parts, one per VAT rate found on the lines
     */
    public static function parts(array $lines, int $discountCents, int $totalCents): array
    {
        $grossPerRate = [];
        foreach ($lines as $line) {
            foreach ($line->vatParts as $part) {
                $grossPerRate[$part->rate->value] = ($grossPerRate[$part->rate->value] ?? 0) + $part->grossCents;
            }
        }
        if ($grossPerRate === [] || $totalCents <= 0) {
            return [];
        }

        $parts = [];
        $assigned = 0;
        $last = array_key_last($grossPerRate);
        foreach ($grossPerRate as $rate => $gross) {
            $share = $rate === $last
                ? (int) round($discountCents * array_sum($grossPerRate) / $totalCents) - $assigned
                : intdiv($discountCents * $gross + intdiv($totalCents, 2), $totalCents);
            $assigned += $share;
            $part = VatPart::forLine(VatRate::from((string) $rate), $share, true);
            $parts[] = new VatPart($part->rate, -$part->grossCents, -$part->vatCents);
        }

        return $parts;
    }
}
