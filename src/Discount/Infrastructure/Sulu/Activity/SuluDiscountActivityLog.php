<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Yiggle\Hive\Discount\Application\Admin\DiscountActivity;
use Yiggle\Hive\Discount\Application\Admin\DiscountActivityLogInterface;
use Yiggle\Hive\Discount\Application\Admin\DiscountActivityType;

/**
 * Collects the activity as a Sulu domain event; Sulu dispatches it to the activity log after the flush.
 *
 * @internal
 */
final readonly class SuluDiscountActivityLog implements DiscountActivityLogInterface
{
    public function __construct(
        private DomainEventCollectorInterface $events,
    ) {
    }

    #[\Override]
    public function record(DiscountActivity $activity): void
    {
        $this->events->collect(match ($activity->type) {
            DiscountActivityType::DiscountCodeRemoved => new DiscountCodeRemovedActivityEvent($activity->uuid, $activity->title),
            DiscountActivityType::DiscountCodeSeriesRemoved => new DiscountCodeSeriesRemovedActivityEvent($activity->uuid, $activity->title),
        });
    }
}
