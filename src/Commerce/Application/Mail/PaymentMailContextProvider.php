<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Mail;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentRetryUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\MailContextProviderInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Payment link of status mails, payment status in the receipt and the `payment_status` (`betaalstatus`) variable.
 *
 * @internal
 */
final readonly class PaymentMailContextProvider implements MailContextProviderInterface
{
    private const string DOMAIN = 'yiggle_form_wizard';

    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
        private CommerceFeature $commerce,
        private TranslatorInterface $translator,
        private ?PaymentRetryUrlGeneratorInterface $retryUrls = null,
    ) {
    }

    #[\Override]
    public function context(WizardFormInterface $form, WizardSubmissionInterface $submission, bool $statusMail): array
    {
        return [
            // The refund mail goes out after payment, so only a mail while the payment is open gets the button.
            'paymentUrl' => $statusMail && $submission->getStatus() === SubmissionStatus::AwaitingPayment ? $this->retryUrls?->generate($submission) : null,
            'paymentStatus' => $this->commerce->collectsPayment($form) ? $this->payments->latestOf($submission)?->getStatus()->value : null,
        ];
    }

    #[\Override]
    public function variables(WizardFormInterface $form, WizardSubmissionInterface $submission): array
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
