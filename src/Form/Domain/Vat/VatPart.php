<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Vat;

use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;

/**
 * The part of a receipt line under one tax decision: the amount paid (gross) and the VAT in it, in cents.
 *
 * @internal
 */
final readonly class VatPart
{
    public function __construct(
        public TaxDecision $tax,
        public int $grossCents,
        public int $vatCents,
    ) {
    }

    /**
     * The one rounding rule: VAT is calculated per receipt line and rounded half up to whole cents.
     * Prices entered including VAT keep their amount; prices excluding VAT get the VAT added.
     */
    public static function forLine(TaxDecision $tax, int $priceCents, bool $includesVat): self
    {
        $rate = $tax->rateBasisPoints;
        if ($includesVat) {
            $net = intdiv($priceCents * 10000 + intdiv(10000 + $rate, 2), 10000 + $rate);

            return new self($tax, $priceCents, $priceCents - $net);
        }

        $vat = intdiv($priceCents * $rate + 5000, 10000);

        return new self($tax, $priceCents + $vat, $vat);
    }

    public function netCents(): int
    {
        return $this->grossCents - $this->vatCents;
    }
}
