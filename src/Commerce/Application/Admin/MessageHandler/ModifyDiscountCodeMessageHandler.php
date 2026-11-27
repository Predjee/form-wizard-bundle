<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\DiscountCodeDataMapper;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\DiscountCodeNotFound;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\ModifyDiscountCodeMessage;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;

/**
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class ModifyDiscountCodeMessageHandler
{
    public function __construct(
        private DiscountCodeRepositoryInterface $codes,
        private DiscountCodeDataMapper $mapper,
    ) {
    }

    public function __invoke(ModifyDiscountCodeMessage $message): DiscountCode
    {
        $code = $this->codes->findByUuid($message->uuid) ?? throw DiscountCodeNotFound::withUuid($message->uuid);
        $this->mapper->apply($code, $message->data);

        return $code;
    }
}
