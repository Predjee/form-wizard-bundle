<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Vat;

use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;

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
    public static function parts(array $lines, int $discountMinor, int $totalMinor): array
    {
        $grossPerRate = [];
        $decisions = [];
        foreach ($lines as $line) {
            foreach ($line->vatParts as $part) {
                $key = $part->tax->key();
                $decisions[$key] = $part->tax;
                $grossPerRate[$key] = ($grossPerRate[$key] ?? 0) + $part->grossMinor;
            }
        }
        if ($grossPerRate === [] || $totalMinor <= 0) {
            return [];
        }

        $parts = [];
        $assigned = 0;
        $last = array_key_last($grossPerRate);
        foreach ($grossPerRate as $key => $gross) {
            $share = $key === $last
                ? (int) round($discountMinor * array_sum($grossPerRate) / $totalMinor) - $assigned
                : intdiv($discountMinor * $gross + intdiv($totalMinor, 2), $totalMinor);
            $assigned += $share;
            $part = VatPart::forLine($decisions[$key], $share, true);
            $parts[] = new VatPart($part->tax, -$part->grossMinor, -$part->vatMinor);
        }

        return $parts;
    }
}
