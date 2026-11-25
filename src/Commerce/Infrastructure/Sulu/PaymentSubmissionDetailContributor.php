<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailContributorInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Payment status in the submission overview and the start, payment and refund of every payment in its timeline.
 *
 * @internal
 */
final readonly class PaymentSubmissionDetailContributor implements SubmissionDetailContributorInterface
{
    private const string DOMAIN = 'yiggle_form_wizard';

    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
        private TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function overview(WizardSubmissionInterface $submission, string $locale): array
    {
        $payment = $this->payments->latestOf($submission);

        return [
            'paymentStatus' => $payment === null
                ? null
                : $this->translator->trans(self::DOMAIN . '.email.status.' . $payment->getStatus()->value, [], self::DOMAIN, $locale),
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
