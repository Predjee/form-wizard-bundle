<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivity;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivityLogInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\DiscountCodeNotFound;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\RemoveDiscountCodeMessage;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;

/**
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class RemoveDiscountCodeMessageHandler
{
    public function __construct(
        private DiscountCodeRepositoryInterface $codes,
        private CommerceActivityLogInterface $activity,
    ) {
    }

    public function __invoke(RemoveDiscountCodeMessage $message): void
    {
        $code = $this->codes->findByUuid($message->uuid) ?? throw DiscountCodeNotFound::withUuid($message->uuid);

        $this->codes->remove($code);
        $this->activity->record(CommerceActivity::discountCodeRemoved($code));
    }
}
