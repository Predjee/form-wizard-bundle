<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Discount\Application\Admin\DiscountActivity;
use Yiggle\Hive\Discount\Application\Admin\DiscountActivityLogInterface;
use Yiggle\Hive\Discount\Application\Admin\DiscountCodeNotFound;
use Yiggle\Hive\Discount\Application\Admin\Message\RemoveDiscountCodeMessage;
use Yiggle\Hive\Discount\Domain\Repository\DiscountCodeRepositoryInterface;

/**
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class RemoveDiscountCodeMessageHandler
{
    public function __construct(
        private DiscountCodeRepositoryInterface $codes,
        private DiscountActivityLogInterface $activity,
    ) {
    }

    public function __invoke(RemoveDiscountCodeMessage $message): void
    {
        $code = $this->codes->findByUuid($message->uuid) ?? throw DiscountCodeNotFound::withUuid($message->uuid);

        $this->codes->remove($code);
        $this->activity->record(DiscountActivity::discountCodeRemoved($code));
    }
}
