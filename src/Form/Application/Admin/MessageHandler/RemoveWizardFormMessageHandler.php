<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\MessageHandler;

use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormActivity;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormActivityLogInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormPageCacheInvalidatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormTrashInterface;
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
        private FormTrashInterface $trash,
        private FormActivityLogInterface $activity,
        private ClockInterface $clock,
        private FormPageCacheInvalidatorInterface $pageCache,
    ) {
    }

    public function __invoke(RemoveWizardFormMessage $message): void
    {
        $form = $this->forms->findByUuid($message->uuid);
        if ($form === null) {
            return;
        }

        $form->moveToTrash($this->clock->now());
        $this->trash->store($form);
        $this->activity->record(FormActivity::removed($form->getUuid(), $form->getTitle()));
        $this->pageCache->invalidate($form->getUuid());
    }
}
