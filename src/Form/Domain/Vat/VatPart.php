<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Vat;

use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;

/**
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
     * The one rounding rule: per receipt line, half up to whole minor units. Prices including VAT keep their amount;
     * prices excluding VAT get it added.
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
