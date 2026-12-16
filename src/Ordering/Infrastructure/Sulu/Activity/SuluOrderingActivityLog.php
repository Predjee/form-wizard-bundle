<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivity;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivityLogInterface;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivityType;

/**
 * Collects the activity as a Sulu domain event; Sulu dispatches it to the activity log after the flush.
 *
 * @internal
 */
final readonly class SuluOrderingActivityLog implements OrderingActivityLogInterface
{
    public function __construct(
        private DomainEventCollectorInterface $events,
    ) {
    }

    #[\Override]
    public function record(OrderingActivity $activity): void
    {
        $this->events->collect(match ($activity->type) {
            OrderingActivityType::ShopSettingsModified => new ShopSettingsModifiedActivityEvent($activity->uuid, $activity->title, $activity->context),
            OrderingActivityType::SubmissionRefunded => new SubmissionRefundedActivityEvent($activity->uuid, $activity->title, $activity->context),
            OrderingActivityType::PaymentReceived,
            OrderingActivityType::PaymentReceiptUndone => new OfflinePaymentActivityEvent($activity->type->value, $activity->uuid, $activity->title, $activity->context),
        });
    }
}
