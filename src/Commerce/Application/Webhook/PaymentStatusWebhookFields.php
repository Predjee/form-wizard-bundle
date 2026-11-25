<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Webhook;

use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Webhook\Application\Payload\WebhookSubmissionFieldsInterface;

/**
 * `submission.paymentStatus`: status of the latest payment, null when none was started.
 *
 * @internal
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
