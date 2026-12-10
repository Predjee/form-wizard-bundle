<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Form\Application\Admin\FormActivity;
use Yiggle\Hive\Form\Application\Admin\FormActivityLogInterface;
use Yiggle\Hive\Form\Application\Admin\FormAggregateUpdater;
use Yiggle\Hive\Form\Application\Admin\Message\CreateFormMessage;
use Yiggle\Hive\Form\Application\Kind\FormKindRegistry;
use Yiggle\Hive\Form\Application\Kind\UnknownFormKind;
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\Model\FormFactoryInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;

/**
 * Does not flush: the dispatcher adds `EnableFlushStamp` and Sulu's flush middleware writes the unit of work.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class CreateFormMessageHandler
{
    public function __construct(
        private FormFactoryInterface $factory,
        private FormRepositoryInterface $forms,
        private FormAggregateUpdater $updater,
        private FormActivityLogInterface $activity,
        private FormKindRegistry $kinds = new FormKindRegistry(),
    ) {
    }

    public function __invoke(CreateFormMessage $message): FormInterface
    {
        try {
            $kind = $this->kinds->get($message->kind);
        } catch (UnknownFormKind $exception) {
            throw new InvalidFormDefinition($exception->getMessage(), previous: $exception);
        }

        // Registered first: sections of other contexts store entities that take the form's identity.
        $form = $this->factory->createNew();
        $form->setKind($message->kind);
        foreach ($kind->requiredSteps() as $position => $required) {
            $form->addStep(new Step()->setTitle($required->title)->setPosition($position)->setKindStep($required->key));
        }
        $this->forms->add($form);
        // A new form has no questions yet, so it cannot be online.
        $form->setPublished(false);
        $this->updater->apply($form, $message->input, $message->payload);
        $this->activity->record(FormActivity::created($form->getUuid(), $form->getTitle(), $message->payload));

        return $form;
    }
}
