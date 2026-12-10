<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Discount\Application\Admin\DiscountActivity;
use Yiggle\Hive\Discount\Application\Admin\DiscountActivityLogInterface;
use Yiggle\Hive\Discount\Application\Admin\DiscountCodeSeriesNotFound;
use Yiggle\Hive\Discount\Application\Admin\Message\RemoveDiscountCodeSeriesMessage;
use Yiggle\Hive\Discount\Domain\Repository\DiscountCodeRepositoryInterface;
use Yiggle\Hive\Discount\Domain\Repository\DiscountCodeSeriesRepositoryInterface;

/**
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class RemoveDiscountCodeSeriesMessageHandler
{
    public function __construct(
        private DiscountCodeSeriesRepositoryInterface $series,
        private DiscountCodeRepositoryInterface $codes,
        private DiscountActivityLogInterface $activity,
    ) {
    }

    public function __invoke(RemoveDiscountCodeSeriesMessage $message): void
    {
        $series = $this->series->findByUuid($message->uuid) ?? throw DiscountCodeSeriesNotFound::withUuid($message->uuid);

        $this->codes->removeSeriesCodes($series->getUuid());
        $this->series->remove($series);
        $this->activity->record(DiscountActivity::discountCodeSeriesRemoved($series));
    }
}
