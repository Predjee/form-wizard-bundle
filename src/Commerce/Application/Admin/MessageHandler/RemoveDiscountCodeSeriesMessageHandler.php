<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivity;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivityLogInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\DiscountCodeSeriesNotFound;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\RemoveDiscountCodeSeriesMessage;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeSeriesRepositoryInterface;

/**
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class RemoveDiscountCodeSeriesMessageHandler
{
    public function __construct(
        private DiscountCodeSeriesRepositoryInterface $series,
        private DiscountCodeRepositoryInterface $codes,
        private CommerceActivityLogInterface $activity,
    ) {
    }

    public function __invoke(RemoveDiscountCodeSeriesMessage $message): void
    {
        $series = $this->series->findByUuid($message->uuid) ?? throw DiscountCodeSeriesNotFound::withUuid($message->uuid);

        $this->codes->removeSeriesCodes($series->getUuid());
        $this->series->remove($series);
        $this->activity->record(CommerceActivity::discountCodeSeriesRemoved($series));
    }
}
