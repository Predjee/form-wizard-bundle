<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application\Mail;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Commerce\CommerceFeature;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\MailContextProviderInterface;
use Yiggle\Hive\Payment\Application\PaymentRetryUrlGeneratorInterface;
use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * Payment link of status mails, payment status in the receipt and the `payment_status` (`betaalstatus`) variable.
 *
 * @internal
 */
final readonly class PaymentMailContextProvider implements MailContextProviderInterface
{
    private const string DOMAIN = 'yiggle_hive';

    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
        private CommerceFeature $commerce,
        private TranslatorInterface $translator,
        private ?PaymentRetryUrlGeneratorInterface $retryUrls = null,
    ) {
    }

    #[\Override]
    public function context(FormInterface $form, SubmissionInterface $submission, bool $statusMail): array
    {
        return [
            // The refund mail goes out after payment, so only a mail while the payment is open gets the button.
            'paymentUrl' => $statusMail && $submission->getStatus() === SubmissionStatus::AwaitingPayment ? $this->retryUrls?->generate($submission) : null,
            'paymentStatus' => $this->commerce->collectsPayment($form) ? $this->payments->latestOf($submission)?->getStatus()->value : null,
        ];
    }

    #[\Override]
    public function variables(FormInterface $form, SubmissionInterface $submission): array
    {
        $payment = $this->commerce->collectsPayment($form) ? $this->payments->latestOf($submission) : null;
        $status = $payment === null
            ? ''
            : $this->translator->trans(self::DOMAIN . '.email.status.' . $payment->getStatus()->value, [], self::DOMAIN);

        return [
            'payment_status' => $status,
            'betaalstatus' => $status,
        ];
    }
}
