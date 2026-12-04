<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu;

use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailContributorInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Payment state in the submission overview, shown as a status badge, whether the order's VAT number still has to be
 * checked in the EU VAT register, and the start, payment and refund of every payment in its timeline.
 *
 * @internal
 */
final readonly class PaymentSubmissionDetailContributor implements SubmissionDetailContributorInterface
{
    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
        private OrderRepositoryInterface $orders,
    ) {
    }

    #[\Override]
    public function overview(WizardSubmissionInterface $submission, string $locale): array
    {
        return [
            'paymentStatus' => $this->payments->latestOf($submission)?->getStatus()->value,
            'vatNumberPending' => $this->orders->findBySubmission($submission)?->getCustomer()->isVatNumberPending() ?? false,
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
