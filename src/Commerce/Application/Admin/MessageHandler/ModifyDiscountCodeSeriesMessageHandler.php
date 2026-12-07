<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Commerce\Application\Admin\DiscountCodeSeriesDataMapper;
use Yiggle\Hive\Commerce\Application\Admin\DiscountCodeSeriesNotFound;
use Yiggle\Hive\Commerce\Application\Admin\Message\ModifyDiscountCodeSeriesMessage;
use Yiggle\Hive\Commerce\Application\Discount\DiscountCodeIssuer;
use Yiggle\Hive\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\Hive\Commerce\Domain\Repository\DiscountCodeSeriesRepositoryInterface;

/**
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class ModifyDiscountCodeSeriesMessageHandler
{
    public function __construct(
        private DiscountCodeSeriesRepositoryInterface $series,
        private DiscountCodeSeriesDataMapper $mapper,
        private DiscountCodeIssuer $issuer,
    ) {
    }

    public function __invoke(ModifyDiscountCodeSeriesMessage $message): DiscountCodeSeries
    {
        $series = $this->series->findByUuid($message->uuid) ?? throw DiscountCodeSeriesNotFound::withUuid($message->uuid);
        $this->mapper->apply($series, $message->data);

        $count = $this->mapper->count($message->data['addCodes'] ?? null, required: false);
        if ($count > 0) {
            $this->issuer->issue($series, $count);
        }

        return $series;
    }
}
