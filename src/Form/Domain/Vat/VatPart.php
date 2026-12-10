<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Vat;

use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;

/**
 * The part of a receipt line under one tax decision: the amount paid (gross) and the VAT in it, in minor units.
 *
 * @internal
 */
final readonly class VatPart
{
    public function __construct(
        public TaxDecision $tax,
        public int $grossMinor,
        public int $vatMinor,
    ) {
    }

    /**
     * The one rounding rule: VAT is calculated per receipt line and rounded half up to whole minor units.
     * Prices entered including VAT keep their amount; prices excluding VAT get the VAT added.
     */
    public static function forLine(TaxDecision $tax, int $priceMinor, bool $includesVat): self
    {
        $rate = $tax->ratePpm;
        $whole = TaxDecision::MAX_RATE_PPM;
        if ($includesVat) {
            $net = intdiv($priceMinor * $whole + intdiv($whole + $rate, 2), $whole + $rate);

            return new self($tax, $priceMinor, $priceMinor - $net);
        }

        $vat = intdiv($priceMinor * $rate + intdiv($whole, 2), $whole);

        return new self($tax, $priceMinor + $vat, $vat);
    }

    public function netMinor(): int
    {
        return $this->grossMinor - $this->vatMinor;
    }
}
