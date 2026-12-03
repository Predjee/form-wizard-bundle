<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Submission\Application\Admin\Message\RemoveSubmissionMessage;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionActivity;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionActivityLogInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionNotFound;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * Only removes the row; the uploaded files are deleted once the removal is flushed, so a failing delete keeps them.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class RemoveSubmissionMessageHandler
{
    public function __construct(
        private WizardSubmissionRepositoryInterface $submissions,
        private SubmissionActivityLogInterface $activity,
    ) {
    }

    public function __invoke(RemoveSubmissionMessage $message): void
    {
        $submission = $this->submissions->findByUuid($message->uuid) ?? throw SubmissionNotFound::withUuid($message->uuid);

        $this->activity->record(SubmissionActivity::removed($submission));
        $this->submissions->remove($submission);
    }
}
