<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Mail;

use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\RefundRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\FormWizardBundle\Mail\Application\Type\LifecycleMailTypeProviderInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Commerce mails: payment failed, payment reminder and refund.
 *
 * @internal
 */
final readonly class PaymentMailTypes implements LifecycleMailTypeProviderInterface
{
    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
        private ?RefundRepositoryInterface $refunds = null,
    ) {
    }

    #[\Override]
    public function mailTypes(): iterable
    {
        return StatusMailType::cases();
    }

    /**
     * The refund mail fits once money of the submission went back; the other mails while the submission still
     * awaits payment and its latest attempt has a matching status.
     */
    #[\Override]
    public function appliesToSubmission(LifecycleMailTypeInterface $type, WizardSubmissionInterface $submission): bool
    {
        if ($type === StatusMailType::PaymentRefunded) {
            return $this->refunds?->hasRefunded($submission) ?? false;
        }
        if (! $type instanceof StatusMailType || $submission->getStatus() !== SubmissionStatus::AwaitingPayment) {
            return false;
        }

        $payment = $this->payments->latestOf($submission);

        return $payment !== null && $type->appliesTo($payment->getStatus());
    }
}
