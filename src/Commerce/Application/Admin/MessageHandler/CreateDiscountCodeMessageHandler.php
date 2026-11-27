<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\DiscountCodeDataMapper;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\CreateDiscountCodeMessage;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;

/**
 * Does not flush: the dispatcher adds `EnableFlushStamp` and Sulu's flush middleware writes the unit of work.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class CreateDiscountCodeMessageHandler
{
    public function __construct(
        private DiscountCodeRepositoryInterface $codes,
        private DiscountCodeDataMapper $mapper,
    ) {
    }

    public function __invoke(CreateDiscountCodeMessage $message): DiscountCode
    {
        $code = new DiscountCode();
        $this->mapper->apply($code, $message->data);
        $this->codes->add($code);

        return $code;
    }
}
