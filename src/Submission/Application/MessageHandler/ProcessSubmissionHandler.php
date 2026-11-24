<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Application\Contract\NotificationDispatcherInterface;
use Yiggle\FormWizardBundle\Application\Contract\NotificationLogInterface;
use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * @internal Messenger handler responsible for processing submissions asynchronously.
 *           This handler is not intended as a public extension point.
 */
#[AsMessageHandler]
final readonly class ProcessSubmissionHandler
{
    public const string TYPE = 'confirmation';

    public function __construct(
        private WizardSubmissionRepositoryInterface $submissions,
        private NotificationDispatcherInterface $notifications,
        private NotificationLogInterface $log,
    ) {
    }

    public function __invoke(ProcessSubmission $message): void
    {
        $submission = $this->submissions->findByUuid($message->submissionUuid);
        if (! $submission || ! $this->log->claim($submission, self::TYPE)) {
            return;
        }

        try {
            $this->notifications->dispatchNotifications($submission->getForm(), $submission);
        } catch (\Throwable $exception) {
            $this->log->release($submission, self::TYPE);
            throw $exception;
        }
    }
}
