<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Domain\Tax;

/**
 * The tax applied to one price: its category, the rate in parts per million (210000 is 21%, 88750 is 8.875%), the
 * jurisdiction whose rate applies, the scheme, what was sold (null on a decision made before 0.6 knew it) and the name
 * of the tax as the regime calls it (`vat`, `tax`, `gst`), which `yiggle_hive.tax.name.<name>` translates. It is
 * decided once and stored on the order line, so a later rate change never alters it.
 *
 * @api
 */
final readonly class TaxDecision
{
    public const int PPM_PER_PERCENT = 10000;

    public const int MAX_RATE_PPM = 100 * self::PPM_PER_PERCENT;

    public const string TAX = 'tax';

    public const int MAX_NAME_LENGTH = 30;

    public function __construct(
        public TaxCategory $category,
        public int $ratePpm,
        public TaxJurisdiction $jurisdiction,
        public TaxScheme $scheme,
        public ?SupplyKind $supplyKind = null,
        public string $taxName = self::TAX,
    ) {
        if ($ratePpm < 0 || $ratePpm > self::MAX_RATE_PPM) {
            throw new \InvalidArgumentException('A tax rate lies between 0 and 100%.');
        }
        if (preg_match('/^[a-z][a-z0-9_]{0,29}$/D', $taxName) !== 1) {
            throw new \InvalidArgumentException('A tax name is up to 30 lowercase letters, digits or _.');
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
        return implode('|', [$this->category->value, $this->ratePpm, $this->jurisdiction->code(), $this->scheme->value, $this->taxName]);
    }
}
