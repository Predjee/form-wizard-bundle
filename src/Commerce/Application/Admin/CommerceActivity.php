<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;

/**
 * An admin change to a discount code, series or the shop settings for the activity log (ADR 004). Carries the id and
 * title instead of the entity, so a removed code can still be described.
 *
 * @internal
 */
final readonly class CommerceActivity
{
    public const string SHOP_SETTINGS_ID = 'shop';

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
}
