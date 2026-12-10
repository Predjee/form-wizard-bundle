<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application\Mail;

use Yiggle\Hive\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\Hive\Notification\Application\Mail\Type\LifecycleMailTypeProviderInterface;
use Yiggle\Hive\Ordering\Domain\Repository\RefundRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Mail\StatusMailType;
use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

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
