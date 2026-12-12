<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application\Admin;

use Yiggle\Hive\Discount\Domain\Model\DiscountCode;
use Yiggle\Hive\Discount\Domain\Model\DiscountCodeSeries;

/**
 * An admin change to a discount code or series for the activity log. Carries id and title instead of the entity, so a
 * removed code can still be described.
 *
 * @internal
 */
final readonly class DiscountActivity
{
    private function __construct(
        public DiscountActivityType $type,
        public string $uuid,
        public string $title,
    ) {
    }

    public static function discountCodeRemoved(DiscountCode $code): self
    {
        return new self(DiscountActivityType::DiscountCodeRemoved, $code->getUuid(), $code->getCode());
    }

    public static function discountCodeSeriesRemoved(DiscountCodeSeries $series): self
    {
        return new self(DiscountActivityType::DiscountCodeSeriesRemoved, $series->getUuid(), $series->getName());
    }
}
