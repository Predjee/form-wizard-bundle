<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop;

use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;

/**
 * One thing in the shop settings an administrator should look at (ADR 021): missing business details, a bundled
 * rate they override, a bundled rate change coming soon, or VAT numbers of EU businesses checked for their format only.
 *
 * @internal
 */
final readonly class ShopSetupIssue
{
    public const string MISSING_DETAILS = 'missing_details';

    public const string RATE_OVERRIDDEN = 'rate_overridden';

    public const string RATE_CHANGE_OVERRIDDEN = 'rate_change_overridden';

    public const string RATE_CHANGE_COMING = 'rate_change_coming';

    public const string VAT_NUMBERS_UNCHECKED = 'vat_numbers_unchecked';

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
}
