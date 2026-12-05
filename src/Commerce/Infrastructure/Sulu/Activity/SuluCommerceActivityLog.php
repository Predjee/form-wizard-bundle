<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivity;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivityLogInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivityType;

/**
 * Collects the activity as a Sulu domain event; Sulu dispatches it to the activity log after the flush.
 *
 * @internal
 */
final readonly class SuluCommerceActivityLog implements CommerceActivityLogInterface
{
    public function __construct(
        private DomainEventCollectorInterface $events,
    ) {
    }

    #[\Override]
    public function record(CommerceActivity $activity): void
    {
        $this->events->collect(match ($activity->type) {
            CommerceActivityType::DiscountCodeRemoved => new DiscountCodeRemovedActivityEvent($activity->uuid, $activity->title),
            CommerceActivityType::DiscountCodeSeriesRemoved => new DiscountCodeSeriesRemovedActivityEvent($activity->uuid, $activity->title),
            CommerceActivityType::ShopSettingsModified => new ShopSettingsModifiedActivityEvent($activity->uuid, $activity->title, $activity->context),
            CommerceActivityType::SubmissionRefunded => new SubmissionRefundedActivityEvent($activity->uuid, $activity->title, $activity->context),
        });
    }
}
