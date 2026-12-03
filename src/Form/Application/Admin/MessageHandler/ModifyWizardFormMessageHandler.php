<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormActivity;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormActivityLogInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormPageCacheInvalidatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Message\ModifyWizardFormMessage;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateUpdater;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormNotFound;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormRevisionConflict;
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
        private FormActivityLogInterface $activity,
        private FormPageCacheInvalidatorInterface $pageCache,
    ) {
    }

    public function __invoke(ModifyWizardFormMessage $message): WizardFormInterface
    {
        $form = $this->forms->findWithStructure($message->uuid) ?? throw WizardFormNotFound::withUuid($message->uuid);
        // A save without a revision comes from an integration that predates FW-911 and is not checked.
        $expected = $message->input->revision;
        if ($expected !== null && $expected !== $form->getRevision()) {
            throw WizardFormRevisionConflict::for($form->getUuid(), $expected, $form->getRevision());
        }

        $this->updater->apply($form, $message->input, $message->payload);
        $form->bumpRevision();
        $this->activity->record(FormActivity::modified($form->getUuid(), $form->getTitle(), $message->payload));
        $this->pageCache->invalidate($form->getUuid());

        return $form;
    }
}
