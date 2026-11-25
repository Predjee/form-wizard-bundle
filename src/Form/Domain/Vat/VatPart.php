<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Vat;

/**
 * The part of a receipt line at one VAT rate: the amount paid (gross) and the VAT in it, in cents.
 *
 * @internal
 */
final readonly class VatPart
{
    public function __construct(
        public VatRate $rate,
        public int $grossCents,
        public int $vatCents,
    ) {
    }

    /**
     * The one rounding rule: VAT is calculated per receipt line and rounded half up to whole cents.
     * Prices entered including VAT keep their amount; prices excluding VAT get the VAT added.
     */
    public static function forLine(VatRate $rate, int $priceCents, bool $includesVat): self
    {
        $percentage = $rate->percentage();
        if ($includesVat) {
            $net = intdiv($priceCents * 100 + intdiv(100 + $percentage, 2), 100 + $percentage);

            return new self($rate, $priceCents, $priceCents - $net);
        }

        $vat = intdiv($priceCents * $percentage + 50, 100);

        return new self($rate, $priceCents + $vat, $vat);
    }

    public function netCents(): int
    {
        return $this->grossCents - $this->vatCents;
    }
}
