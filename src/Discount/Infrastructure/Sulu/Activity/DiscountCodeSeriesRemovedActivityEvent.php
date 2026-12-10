<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Infrastructure\Sulu\Activity;

use Yiggle\Hive\Discount\Application\Admin\DiscountAdminKeys;

/**
 * @internal
 */
final class DiscountCodeSeriesRemovedActivityEvent extends DiscountActivityEvent
{
    public function getEventType(): string
    {
        return 'removed';
    }

    public function getResourceKey(): string
    {
        return DiscountAdminKeys::RESOURCE_KEY_DISCOUNT_SERIES;
    }
}
