<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application\Privacy;

use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\Hive\Shared\Domain\Money\Currency;
use Yiggle\Hive\Submission\Application\Privacy\PersonalDataSectionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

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
    public function summarize(SubmissionInterface $submission): string
    {
        return $this->payments->latestOf($submission)?->getStatus()->value ?? '';
    }

    #[\Override]
    public function export(SubmissionInterface $submission): array
    {
        return array_map(static fn (SubmissionPaymentInterface $payment): array => [
            'provider' => $payment->getProvider(),
            'reference' => $payment->getProviderReference(),
            'status' => $payment->getStatus()->value,
            'amount' => Currency::of($payment->getCurrency())->toDecimal($payment->getAmountMinor()),
            'currency' => $payment->getCurrency(),
            'createdAt' => $payment->getCreatedAt()->format(\DATE_ATOM),
        ], $this->payments->paymentsOf($submission));
    }
}
