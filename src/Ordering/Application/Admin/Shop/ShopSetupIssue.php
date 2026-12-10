<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Shop;

use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * One thing in the shop settings an administrator should look at: missing business details, a category without a
 * rate, a bundled rate they override, a bundled rate change coming soon, VAT numbers of EU businesses checked for their format only,
 * or differences with the official rates.
 *
 * @internal
 */
final readonly class ShopSetupIssue
{
    public const string MISSING_DETAILS = 'missing_details';

    public const string RATE_MISSING = 'rate_missing';

    public const string RATE_OVERRIDDEN = 'rate_overridden';

    public const string RATE_CHANGE_OVERRIDDEN = 'rate_change_overridden';

    public const string RATE_CHANGE_COMING = 'rate_change_coming';

    public const string VAT_NUMBERS_UNCHECKED = 'vat_numbers_unchecked';

    public const string OFFICIAL_RATES_DIFFER = 'official_rates_differ';

    public const string EU_THRESHOLD_UNANSWERED = 'eu_threshold_unanswered';

    /**
     * @param list<string> $settings names of missing settings
     */
    private function __construct(
        public string $type,
        public array $settings = [],
        public ?TaxCategory $category = null,
        public ?string $rate = null,
        public ?string $otherRate = null,
        public ?\DateTimeImmutable $date = null,
        public ?int $count = null,
    ) {
    }

    /**
     * @param non-empty-list<string> $settings
     */
    public static function missingDetails(array $settings): self
    {
        return new self(self::MISSING_DETAILS, $settings);
    }

    /**
     * The administrator's rate applies where the bundled rate in force says otherwise.
     */
    public static function rateMissing(TaxCategory $category): self
    {
        return new self(self::RATE_MISSING, category: $category);
    }

    public static function rateOverridden(TaxCategory $category, string $yours, string $bundled): self
    {
        return new self(self::RATE_OVERRIDDEN, category: $category, rate: $yours, otherRate: $bundled);
    }

    /**
     * The administrator's rate replaces a bundled change that has not taken effect yet.
     */
    public static function rateChangeOverridden(TaxCategory $category, string $yours, string $bundled, \DateTimeImmutable $since): self
    {
        return new self(self::RATE_CHANGE_OVERRIDDEN, category: $category, rate: $yours, otherRate: $bundled, date: $since);
    }

    public static function rateChangeComing(TaxCategory $category, string $from, string $to, \DateTimeImmutable $since): self
    {
        return new self(self::RATE_CHANGE_COMING, category: $category, rate: $to, otherRate: $from, date: $since);
    }

    public static function vatNumbersUnchecked(): self
    {
        return new self(self::VAT_NUMBERS_UNCHECKED);
    }

    /**
     * The form sells goods sent or something digital, and the shop settings do not say yet whether the seller is
     * above the EU threshold.
     */
    public static function euThresholdUnanswered(): self
    {
        return new self(self::EU_THRESHOLD_UNANSWERED);
    }

    /**
     * The weekly check found differences with the official rates; the shop settings list them.
     */
    public static function officialRatesDiffer(int $count): self
    {
        return new self(self::OFFICIAL_RATES_DIFFER, count: $count);
    }
}
