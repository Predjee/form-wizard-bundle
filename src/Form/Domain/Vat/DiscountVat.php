<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Vat;

use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine;

/**
 * A discount lowers every tax decision in proportion to its share of the total; the last rate takes the rounding rest.
 *
 * @internal
 */
final class DiscountVat
{
    /**
     * @param list<ReceiptLine> $lines the receipt lines the discount applies to
     * @return list<VatPart> negative parts, one per tax decision found on the lines
     */
    public static function parts(array $lines, int $discountCents, int $totalCents): array
    {
        $grossPerRate = [];
        $decisions = [];
        foreach ($lines as $line) {
            foreach ($line->vatParts as $part) {
                $key = $part->tax->key();
                $decisions[$key] = $part->tax;
                $grossPerRate[$key] = ($grossPerRate[$key] ?? 0) + $part->grossCents;
            }
        }
        if ($grossPerRate === [] || $totalCents <= 0) {
            return [];
        }

        $parts = [];
        $assigned = 0;
        $last = array_key_last($grossPerRate);
        foreach ($grossPerRate as $key => $gross) {
            $share = $key === $last
                ? (int) round($discountCents * array_sum($grossPerRate) / $totalCents) - $assigned
                : intdiv($discountCents * $gross + intdiv($totalCents, 2), $totalCents);
            $assigned += $share;
            $part = VatPart::forLine($decisions[$key], $share, true);
            $parts[] = new VatPart($part->tax, -$part->grossCents, -$part->vatCents);
        }

        return $parts;
    }
}
