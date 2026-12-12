<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application\Webhook;

use Yiggle\Hive\Notification\Application\Webhook\Payload\WebhookPayloadContributorInterface;
use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * `submission.paymentStatus`: status of the latest payment, null when none was started.
 *
 * @internal
 */
final readonly class PaymentStatusWebhookFields implements WebhookPayloadContributorInterface
{
    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
    ) {
    }

    #[\Override]
    public function submissionFields(SubmissionInterface $submission): array
    {
        return [
            'paymentStatus' => $this->payments->latestOf($submission)?->getStatus()->value,
        ];
    }

    #[\Override]
    public function sections(SubmissionInterface $submission): array
    {
        return [];
    }
}
