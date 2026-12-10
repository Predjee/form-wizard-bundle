<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Domain\Tax;

/**
 * The tax applied to one price: its category, the rate in parts per million (210000 is 21%, 88750 is 8.875%), the
 * jurisdiction whose rate applies, the scheme and what was sold (null on a decision made before 0.6 knew it). It is
 * decided once and stored on the order line, so a later rate change never alters it.
 *
 * @api
 */
final readonly class TaxDecision
{
    public const int PPM_PER_PERCENT = 10000;

    public const int MAX_RATE_PPM = 100 * self::PPM_PER_PERCENT;

    public function __construct(
        public TaxCategory $category,
        public int $ratePpm,
        public TaxJurisdiction $jurisdiction,
        public TaxScheme $scheme,
        public ?SupplyKind $supplyKind = null,
    ) {
        if ($ratePpm < 0 || $ratePpm > self::MAX_RATE_PPM) {
            throw new \InvalidArgumentException('A tax rate lies between 0 and 100%.');
        }
    }

    public function isExempt(): bool
    {
        return $this->scheme === TaxScheme::Exempt;
    }

    /**
     * The rate as people write it: `21`, `5.5`, `8.875`.
     */
    public function getPercentage(): string
    {
        return self::percentageOf($this->ratePpm);
    }

    public static function percentageOf(int $ratePpm): string
    {
        return rtrim(rtrim(number_format($ratePpm / self::PPM_PER_PERCENT, 4, '.', ''), '0'), '.');
    }

    /**
     * Two decisions with the same key are one row of a tax breakdown; what was sold does not split a row.
     */
    public function key(): string
    {
        return implode('|', [$this->category->value, $this->ratePpm, $this->jurisdiction->code(), $this->scheme->value]);
    }
}
