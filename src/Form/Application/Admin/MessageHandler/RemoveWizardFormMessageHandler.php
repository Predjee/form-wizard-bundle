<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\MessageHandler;

use Psr\Clock\ClockInterface;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Form\Application\Admin\Activity\WizardFormRemovedActivityEvent;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\Message\RemoveWizardFormMessage;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;

/**
 * Moves the form to Sulu's trash; it is deleted for good when the trash item is removed (ADR 004 §3).
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class RemoveWizardFormMessageHandler
{
    public function __construct(
        private WizardFormRepositoryInterface $forms,
        private TrashManagerInterface $trash,
        private DomainEventCollectorInterface $activity,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(RemoveWizardFormMessage $message): void
    {
        $form = $this->forms->findByUuid($message->uuid);
        if ($form === null) {
            return;
        }

        $form->moveToTrash($this->clock->now());
        $this->trash->store(FormAdminKeys::RESOURCE_KEY, $form);
        $this->activity->collect(new WizardFormRemovedActivityEvent($form->getUuid(), $form->getTitle()));
    }
}
