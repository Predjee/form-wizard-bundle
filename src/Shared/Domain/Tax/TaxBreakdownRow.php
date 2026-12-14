<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Domain\Tax;

/**
 * One row of a tax breakdown: the amounts under one rate, scheme, jurisdiction and tax name, in minor units. Categories
 * with the same rate share a row, as on the invoice.
 *
 * @internal
 */
final readonly class TaxBreakdownRow
{
    public TaxRowKind $kind;

    public function __construct(
        public TaxScheme $scheme,
        public int $ratePpm,
        public TaxJurisdiction $jurisdiction,
        public string $taxName,
        public int $netMinor = 0,
        public int $taxMinor = 0,
        public int $grossMinor = 0,
    ) {
        $this->kind = TaxRowKind::of($scheme);
    }

    public static function of(TaxDecision $tax): self
    {
        return new self($tax->scheme, $tax->ratePpm, $tax->jurisdiction, $tax->taxName);
    }

    /**
     * Two decisions with the same key are one row.
     */
    public static function keyOf(TaxDecision $tax): string
    {
        return implode('|', [$tax->ratePpm, $tax->scheme->value, $tax->jurisdiction->code(), $tax->taxName]);
    }

    public function plus(int $netMinor, int $taxMinor, int $grossMinor): self
    {
        return new self($this->scheme, $this->ratePpm, $this->jurisdiction, $this->taxName, $this->netMinor + $netMinor, $this->taxMinor + $taxMinor, $this->grossMinor + $grossMinor);
    }

    /**
     * The rate as people write it: `21`, `5.5`, `8.875`.
     */
    public function getPercentage(): string
    {
        return TaxDecision::percentageOf($this->ratePpm);
    }

    public function isExempt(): bool
    {
        return $this->kind === TaxRowKind::Exempt;
    }

    public function showsToConsumer(): bool
    {
        return $this->kind->showsToConsumer($this->taxMinor);
    }
}
