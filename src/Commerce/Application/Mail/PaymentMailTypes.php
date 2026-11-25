<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Mail;

use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\FormWizardBundle\Mail\Application\Type\LifecycleMailTypeProviderInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Commerce mails: payment failed and payment reminder.
 *
 * @internal
 */
final readonly class PaymentMailTypes implements LifecycleMailTypeProviderInterface
{
    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
    ) {
    }

    #[\Override]
    public function mailTypes(): iterable
    {
        return StatusMailType::cases();
    }

    /**
     * The mail fits while the submission still awaits payment and its latest attempt has a matching status.
     */
    #[\Override]
    public function appliesToSubmission(LifecycleMailTypeInterface $type, WizardSubmissionInterface $submission): bool
    {
        if (! $type instanceof StatusMailType || $submission->getStatus() !== SubmissionStatus::AwaitingPayment) {
            return false;
        }

        $payment = $this->payments->latestOf($submission);

        return $payment !== null && $type->appliesTo($payment->getStatus());
    }
}
