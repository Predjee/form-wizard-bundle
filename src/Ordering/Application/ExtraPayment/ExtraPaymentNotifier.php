<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\ExtraPayment;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Yiggle\Hive\Notification\Application\Mail\Port\ConfirmationMailerInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\SentMailLogInterface;
use Yiggle\Hive\Ordering\Domain\Event\ExtraPaymentReceivedEvent;
use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentRepositoryInterface;

/**
 * Sends the organisation's mail again for each extra payment, once per payment, so someone sends the money back.
 * A mail that cannot go out never fails the payment that is being followed; the inbox still flags it.
 *
 * @internal
 */
final readonly class ExtraPaymentNotifier
{
    public const string MAIL_TYPE = 'extra_payment';

    private const string OCCURRENCE_SEPARATOR = ':';

    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
        private SentMailLogInterface $log,
        private ConfirmationMailerInterface $mailer,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    #[AsEventListener]
    public function __invoke(ExtraPaymentReceivedEvent $event): void
    {
        $submission = $event->order->getSubmission();
        $settings = $submission->getForm()->getMailSettings();
        if ($settings->isDisableAdminMails() || $settings->getReceivers() === []) {
            return;
        }
        // The attempt's number keeps the log type short; payment ids do not fit.
        $attempt = array_search($event->payment, $this->payments->paymentsOf($submission), true);
        $type = self::MAIL_TYPE . self::OCCURRENCE_SEPARATOR . ($attempt === false ? 0 : $attempt + 1);
        if (! $this->log->claim($submission, $type)) {
            return;
        }

        try {
            $this->mailer->sendAdminMail($submission);
        } catch (\Throwable $exception) {
            $this->log->release($submission, $type);
            $this->logger->error('Yiggle Hive: the mail about extra payment {payment} could not be sent.', [
                'payment' => $event->payment->getId(),
                'exception' => $exception,
            ]);

            return;
        }
        $this->log->markSent($submission, $type);
    }
}
