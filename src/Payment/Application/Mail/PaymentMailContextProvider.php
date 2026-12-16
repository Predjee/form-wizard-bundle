<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application\Mail;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\MailContextProviderInterface;
use Yiggle\Hive\Payment\Application\FormCharges;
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

    private const string STATUS = 'payment_status';

    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
        private FormCharges $charges,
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
            'paymentStatus' => $this->charges->collectsOnline($form) ? $this->payments->latestOf($submission)?->getStatus()->value : null,
        ];
    }

    #[\Override]
    public function variableNames(FormInterface $form): array
    {
        return $this->charges->collectsOnline($form) ? [self::STATUS] : [];
    }

    #[\Override]
    public function variables(FormInterface $form, SubmissionInterface $submission, ReceiptInterface $receipt): array
    {
        $payment = $this->charges->collectsOnline($form) ? $this->payments->latestOf($submission) : null;
        $status = $payment === null
            ? ''
            : $this->translator->trans(self::DOMAIN . '.commerce.payment_status.' . $payment->getStatus()->value, [], self::DOMAIN);

        return [
            self::STATUS => $status,
            'betaalstatus' => $status,
        ];
    }
}
