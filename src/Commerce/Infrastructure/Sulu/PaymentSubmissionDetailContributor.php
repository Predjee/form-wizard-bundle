<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu;

use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailContributorInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Payment state in the submission overview, shown as a status badge, and the start, payment and refund of every
 * payment in its timeline.
 *
 * @internal
 */
final readonly class PaymentSubmissionDetailContributor implements SubmissionDetailContributorInterface
{
    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
    ) {
    }

    #[\Override]
    public function overview(WizardSubmissionInterface $submission, string $locale): array
    {
        return [
            'paymentStatus' => $this->payments->latestOf($submission)?->getStatus()->value,
        ];
    }

    #[\Override]
    public function timeline(WizardSubmissionInterface $submission): array
    {
        $events = [];
        foreach ($this->payments->paymentsOf($submission) as $payment) {
            foreach ([
                'payment_started' => $payment->getStartedAt(),
                'paid' => $payment->getPaidAt(),
                'refunded' => $payment->getRefundedAt(),
            ] as $label => $at) {
                if ($at !== null) {
                    $events[] = [$label, $at];
                }
            }
        }

        return $events;
    }
}
