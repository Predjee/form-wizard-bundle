<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\MessageHandler;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\Hive\Notification\Application\Mail\Message\SendStatusMail;
use Yiggle\Hive\Notification\Application\Mail\Port\SentMailLogInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\StatusMailerInterface;
use Yiggle\Hive\Notification\Application\Mail\Type\LifecycleMailTypeRegistry;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * @internal
 */
#[AsMessageHandler]
final readonly class SendStatusMailHandler
{
    public const string OCCURRENCE_SEPARATOR = ':';

    public function __construct(
        private WizardSubmissionRepositoryInterface $submissions,
        private SentMailLogInterface $log,
        private StatusMailerInterface $mailer,
        private LifecycleMailTypeRegistry $mailTypes,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    public function __invoke(SendStatusMail $message): void
    {
        $type = $this->mailTypes->get($message->type);
        $submission = $this->submissions->findByUuid($message->submissionUuid);
        if ($type === null || $submission === null || ! $this->isDue($submission, $type)) {
            return;
        }

        $key = $message->occurrence === null ? $type->key() : $type->key() . self::OCCURRENCE_SEPARATOR . $message->occurrence;
        if (! $this->log->claim($submission, $key)) {
            return;
        }

        try {
            $sent = $this->mailer->sendStatusMail($submission, $type);
        } catch (\Throwable $exception) {
            $this->log->release($submission, $key);
            throw $exception;
        }

        if ($sent) {
            $this->log->markSent($submission, $key);
        } else {
            $this->log->release($submission, $key);
        }
    }

    // Settings and status are checked when sending, so a payment made or a mail switched off in the meantime wins.
    private function isDue(WizardSubmissionInterface $submission, LifecycleMailTypeInterface $type): bool
    {
        $settings = $submission->getForm()->getMailSettings()->getStatusMail($type);
        if (! $settings->enabled || ! $this->mailTypes->appliesToSubmission($type, $submission)) {
            return false;
        }

        return ! $type->isDelayed()
            || $submission->getCreatedAt()->modify(sprintf('+%d hours', $settings->afterHours)) <= $this->clock->now();
    }
}
