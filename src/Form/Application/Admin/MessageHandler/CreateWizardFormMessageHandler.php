<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormActivity;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormActivityLogInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Message\CreateWizardFormMessage;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateUpdater;
use Yiggle\FormWizardBundle\Form\Application\Kind\FormKindRegistry;
use Yiggle\FormWizardBundle\Form\Application\Kind\UnknownFormKind;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormFactoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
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
        private FormActivityLogInterface $activity,
        private FormKindRegistry $kinds = new FormKindRegistry(),
    ) {
    }

    public function __invoke(CreateWizardFormMessage $message): WizardFormInterface
    {
        try {
            $kind = $this->kinds->get($message->kind);
        } catch (UnknownFormKind $exception) {
            throw new InvalidWizardDefinition($exception->getMessage(), previous: $exception);
        }

        // Registered first: sections of other contexts store entities that take the form's identity.
        $form = $this->factory->createNew();
        $form->setKind($message->kind);
        foreach ($kind->requiredSteps() as $position => $required) {
            $form->addStep((new WizardStep())->setTitle($required->title)->setPosition($position)->setKindStep($required->key));
        }
        $this->forms->add($form);
        // A new form has no questions yet, so it cannot be online (FW-926).
        $form->setPublished(false);
        $this->updater->apply($form, $message->input, $message->payload);
        $this->activity->record(FormActivity::created($form->getUuid(), $form->getTitle(), $message->payload));

        return $form;
    }
}
