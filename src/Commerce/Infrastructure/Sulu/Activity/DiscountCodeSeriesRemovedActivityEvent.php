<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Sulu\Activity;

use Yiggle\Hive\Commerce\Application\Admin\CommerceAdminKeys;

/**
 * @internal
 */
final class DiscountCodeSeriesRemovedActivityEvent extends CommerceActivityEvent
{
    public function getEventType(): string
    {
        return 'removed';
    }

    public function getResourceKey(): string
    {
        return CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_SERIES;
    }
}
