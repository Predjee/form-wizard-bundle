<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Privacy;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Privacy\PersonalDataSectionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * The payment attempts of a submission in personal-data requests.
 *
 * @internal
 */
final readonly class PaymentPersonalDataSection implements PersonalDataSectionInterface
{
    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
    ) {
    }

    #[\Override]
    public function key(): string
    {
        return 'payments';
    }

    #[\Override]
    public function label(): string
    {
        return 'Payment';
    }

    #[\Override]
    public function summarize(WizardSubmissionInterface $submission): string
    {
        return $this->payments->latestOf($submission)?->getStatus()->value ?? '';
    }

    #[\Override]
    public function export(WizardSubmissionInterface $submission): array
    {
        return array_map(static fn (SubmissionPayment $payment): array => [
            'provider' => $payment->getProvider(),
            'reference' => $payment->getProviderReference(),
            'status' => $payment->getStatus()->value,
            'amount' => $payment->getAmount(),
            'currency' => $payment->getCurrency(),
            'createdAt' => $payment->getCreatedAt()->format(\DATE_ATOM),
        ], $this->payments->paymentsOf($submission));
    }
}
