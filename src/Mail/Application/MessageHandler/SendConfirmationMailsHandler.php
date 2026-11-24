<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Mail\Application\Port\SentMailLogInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\SubmissionMailerInterface;
use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * Sends the organisation and confirmation mails of a finished submission once, logged under {@see self::TYPE}.
 *
 * @internal
 */
#[AsMessageHandler]
final readonly class SendConfirmationMailsHandler
{
    public const string TYPE = 'confirmation';

    public function __construct(
        private WizardSubmissionRepositoryInterface $submissions,
        private SubmissionMailerInterface $mailer,
        private SentMailLogInterface $log,
    ) {
    }

    public function __invoke(ProcessSubmission $message): void
    {
        $submission = $this->submissions->findByUuid($message->submissionUuid);
        if (! $submission || ! $this->log->claim($submission, self::TYPE)) {
            return;
        }

        try {
            $this->mailer->sendSubmissionMails($submission->getForm(), $submission);
        } catch (\Throwable $exception) {
            $this->log->release($submission, self::TYPE);
            throw $exception;
        }
    }
}
