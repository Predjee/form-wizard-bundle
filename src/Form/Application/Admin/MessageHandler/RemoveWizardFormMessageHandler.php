<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Form\Application\Admin\Message\RemoveWizardFormMessage;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;

/**
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class RemoveWizardFormMessageHandler
{
    public function __construct(
        private WizardFormRepositoryInterface $forms,
    ) {
    }

    public function __invoke(RemoveWizardFormMessage $message): void
    {
        $form = $this->forms->findByUuid($message->uuid);
        if ($form !== null) {
            $this->forms->remove($form);
        }
    }
}
