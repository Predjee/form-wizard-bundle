<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\MessageHandler;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Form\Application\Admin\Activity\WizardFormModifiedActivityEvent;
use Yiggle\FormWizardBundle\Form\Application\Admin\Message\ModifyWizardFormMessage;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateUpdater;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormNotFound;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;

/**
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class ModifyWizardFormMessageHandler
{
    public function __construct(
        private WizardFormRepositoryInterface $forms,
        private WizardFormAggregateUpdater $updater,
        private DomainEventCollectorInterface $activity,
    ) {
    }

    public function __invoke(ModifyWizardFormMessage $message): WizardFormInterface
    {
        $form = $this->forms->findWithStructure($message->uuid) ?? throw WizardFormNotFound::withUuid($message->uuid);
        $this->updater->apply($form, $message->input, $message->payload);
        $this->activity->collect(
            new WizardFormModifiedActivityEvent($form->getUuid(), $form->getTitle(), $message->payload),
        );

        return $form;
    }
}
