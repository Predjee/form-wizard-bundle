<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\DiscountCodeSeriesDataMapper;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\CreateDiscountCodeSeriesMessage;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountCodeIssuer;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeSeriesRepositoryInterface;

/**
 * Does not flush: the series and all its codes are written in one go by Sulu's flush middleware.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class CreateDiscountCodeSeriesMessageHandler
{
    public function __construct(
        private DiscountCodeSeriesRepositoryInterface $series,
        private DiscountCodeSeriesDataMapper $mapper,
        private DiscountCodeIssuer $issuer,
    ) {
    }

    public function __invoke(CreateDiscountCodeSeriesMessage $message): DiscountCodeSeries
    {
        $series = new DiscountCodeSeries();
        $this->mapper->apply($series, $message->data);
        $this->mapper->applyCodeFormat($series, $message->data);
        $count = $this->mapper->count($message->data['count'] ?? null, required: true);

        $this->series->add($series);
        $this->issuer->issue($series, $count);

        return $series;
    }
}
