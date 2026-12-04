<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Activity;

use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;

/**
 * @internal
 */
final class DiscountCodeRemovedActivityEvent extends CommerceActivityEvent
{
    public function getEventType(): string
    {
        return 'removed';
    }

    public function getResourceKey(): string
    {
        return CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_CODES;
    }
}
