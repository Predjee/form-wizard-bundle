<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\MessageHandler;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Form\Application\Admin\Activity\WizardFormRemovedActivityEvent;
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
        private DomainEventCollectorInterface $activity,
    ) {
    }

    public function __invoke(RemoveWizardFormMessage $message): void
    {
        $form = $this->forms->findByUuid($message->uuid);
        if ($form !== null) {
            $this->forms->remove($form);
            $this->activity->collect(new WizardFormRemovedActivityEvent($form->getUuid(), $form->getTitle()));
        }
    }
}
