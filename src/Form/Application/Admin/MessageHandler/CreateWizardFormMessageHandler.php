<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\MessageHandler;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Form\Application\Admin\Activity\WizardFormCreatedActivityEvent;
use Yiggle\FormWizardBundle\Form\Application\Admin\Message\CreateWizardFormMessage;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateUpdater;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormFactoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;

/**
 * Does not flush: the dispatcher adds `EnableFlushStamp` and Sulu's flush middleware writes the unit of work.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class CreateWizardFormMessageHandler
{
    public function __construct(
        private WizardFormFactoryInterface $factory,
        private WizardFormRepositoryInterface $forms,
        private WizardFormAggregateUpdater $updater,
        private DomainEventCollectorInterface $activity,
    ) {
    }

    public function __invoke(CreateWizardFormMessage $message): WizardFormInterface
    {
        // Registered first: sections of other contexts store entities that take the form's identity.
        $form = $this->factory->createNew();
        $this->forms->add($form);
        $this->updater->apply($form, $message->input, $message->payload);
        $this->activity->collect(
            new WizardFormCreatedActivityEvent($form->getUuid(), $form->getTitle(), $message->payload),
        );

        return $form;
    }
}
