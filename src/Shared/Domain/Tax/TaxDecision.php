<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Domain\Tax;

/**
 * The VAT applied to one price: its category, the rate in basis points (2100 is 21%), the country whose rate applies,
 * the scheme and what was sold (ADR 027; null on a decision made before 0.6 knew it). It is decided once and stored
 * on the order line, so a later rate change never alters it.
 *
 * @api
 */
final readonly class TaxDecision
{
    public function __construct(
        public TaxCategory $category,
        public int $rateBasisPoints,
        public string $country,
        public TaxScheme $scheme,
        public ?SupplyKind $supplyKind = null,
    ) {
        if ($rateBasisPoints < 0 || $rateBasisPoints > 10000) {
            throw new \InvalidArgumentException('A VAT rate lies between 0 and 100%.');
        }
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw new \InvalidArgumentException('A VAT country is a two-letter ISO 3166 code.');
        }
    }

    public function isExempt(): bool
    {
        return $this->scheme === TaxScheme::Exempt;
    }

    /**
     * The rate as people write it: `21`, `5.5`, `25.5`.
     */
    public function getPercentage(): string
    {
        return rtrim(rtrim(number_format($this->rateBasisPoints / 100, 2, '.', ''), '0'), '.');
    }

    /**
     * Two decisions with the same key are one row of a VAT breakdown; what was sold does not split a row.
     */
    public function key(): string
    {
        return implode('|', [$this->category->value, $this->rateBasisPoints, $this->country, $this->scheme->value]);
    }
}
