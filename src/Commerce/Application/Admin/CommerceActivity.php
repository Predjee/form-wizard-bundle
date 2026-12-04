<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;

/**
 * An admin change to a discount code or series for the activity log (ADR 004). Carries the uuid and title instead of
 * the entity, so a removed code can still be described.
 *
 * @internal
 */
final readonly class CommerceActivity
{
    private function __construct(
        public CommerceActivityType $type,
        public string $uuid,
        public string $title,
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
}
