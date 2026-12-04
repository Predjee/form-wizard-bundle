<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\TaxRateEntry;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\TaxRatePercentage;

/**
 * An admin change to a discount code, series or the shop settings for the activity log (ADR 004). Carries the id and
 * title instead of the entity, so a removed code can still be described.
 *
 * @internal
 */
final readonly class CommerceActivity
{
    public const string SHOP_SETTINGS_ID = 'shop';

    public const string TAX_RATE = 'taxRate';

    /**
     * @param array<string, mixed> $context stored with the entry, such as the old and new values of a change
     */
    private function __construct(
        public CommerceActivityType $type,
        public string $uuid,
        public string $title,
        public array $context = [],
    ) {
    }

    public static function discountCodeRemoved(DiscountCode $code): self
    {
        return new self(CommerceActivityType::DiscountCodeRemoved, $code->getUuid(), $code->getCode());
    }

    public static function discountCodeSeriesRemoved(DiscountCodeSeries $series): self
    {
        return new self(CommerceActivityType::DiscountCodeSeriesRemoved, $series->getUuid(), $series->getName());
    }

    /**
     * @param array<string, array{old: string|int|bool|null, new: string|int|bool|null}> $changes by setting name
     */
    public static function shopSettingsModified(ShopSettings $settings, array $changes): self
    {
        return new self(CommerceActivityType::ShopSettingsModified, self::SHOP_SETTINGS_ID, $settings->getCompanyName() ?? '', [
            'changes' => $changes,
        ]);
    }

    /**
     * Logged as a change of the shop settings: the entry as the old value when removed, as the new one when added.
     */
    public static function taxRateAdded(?ShopSettings $settings, TaxRateEntry $entry): self
    {
        return self::shopSettingsModified($settings ?? new ShopSettings(), [
            self::TAX_RATE => [
                'old' => null,
                'new' => self::describe($entry),
            ],
        ]);
    }

    public static function taxRateRemoved(?ShopSettings $settings, TaxRateEntry $entry): self
    {
        return self::shopSettingsModified($settings ?? new ShopSettings(), [
            self::TAX_RATE => [
                'old' => self::describe($entry),
                'new' => null,
            ],
        ]);
    }

    /**
     * Such as `NL standard 9% from 2027-01-01`.
     */
    private static function describe(TaxRateEntry $entry): string
    {
        return \sprintf(
            '%s %s %s%% from %s',
            $entry->getCountry(),
            $entry->getCategory()->value,
            TaxRatePercentage::fromBasisPoints($entry->getRateBasisPoints()),
            $entry->getValidFrom()->format('Y-m-d'),
        );
    }
}
