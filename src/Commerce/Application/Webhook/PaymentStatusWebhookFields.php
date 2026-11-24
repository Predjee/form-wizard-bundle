<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Webhook;

use Yiggle\FormWizardBundle\Application\Webhook\WebhookSubmissionFieldsInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * `submission.paymentStatus`: status of the latest payment, null when none was started.
 */
final readonly class PaymentStatusWebhookFields implements WebhookSubmissionFieldsInterface
{
    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
    ) {
    }

    #[\Override]
    public function fields(WizardSubmissionInterface $submission): array
    {
        return [
            'paymentStatus' => $this->payments->latestOf($submission)?->getStatus()->value,
        ];
    }
}
