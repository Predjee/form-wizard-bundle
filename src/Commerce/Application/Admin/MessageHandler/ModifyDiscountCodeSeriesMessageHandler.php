<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\DiscountCodeSeriesDataMapper;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\DiscountCodeSeriesNotFound;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\ModifyDiscountCodeSeriesMessage;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountCodeIssuer;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeSeriesRepositoryInterface;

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
