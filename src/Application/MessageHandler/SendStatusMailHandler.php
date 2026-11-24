<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Application\Contract\NotificationLogInterface;
use Yiggle\FormWizardBundle\Application\Contract\StatusMailerInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMailType;
use Yiggle\FormWizardBundle\Message\SendStatusMail;

/**
 * @internal
 */
#[AsMessageHandler]
final readonly class SendStatusMailHandler
{
    public function __construct(
        private WizardSubmissionRepositoryInterface $submissions,
        private NotificationLogInterface $log,
        private StatusMailerInterface $mailer,
    ) {
    }

    public function __invoke(SendStatusMail $message): void
    {
        $type = StatusMailType::tryFrom($message->type);
        $submission = $this->submissions->findByUuid($message->submissionUuid);
        if ($type === null || $submission === null || ! $this->isDue($submission, $type)) {
            return;
        }

        if (! $this->log->claim($submission, $type->value)) {
            return;
        }

        try {
            $sent = $this->mailer->sendStatusMail($submission, $type);
        } catch (\Throwable $exception) {
            $this->log->release($submission, $type->value);
            throw $exception;
        }

        if (! $sent) {
            $this->log->release($submission, $type->value);
        }
    }

    // Settings and status are checked when sending, so a payment made or a mail switched off in the meantime wins.
    private function isDue(WizardSubmissionInterface $submission, StatusMailType $type): bool
    {
        $settings = $submission->getForm()->getMailSettings()->getStatusMail($type);
        if (! $settings->enabled || ! $type->appliesTo($submission->getStatus())) {
            return false;
        }

        return $type !== StatusMailType::PaymentReminder
            || $submission->getCreatedAt()->modify(sprintf('+%d hours', $settings->afterHours)) <= new \DateTimeImmutable();
    }
}
