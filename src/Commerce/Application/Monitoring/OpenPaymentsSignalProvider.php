<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Monitoring;

use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Processing\Application\Monitoring\ProcessingHealth;
use Yiggle\FormWizardBundle\Processing\Application\Monitoring\ProcessingSignalProviderInterface;
use Yiggle\FormWizardBundle\Processing\Application\Monitoring\Signal;
use Yiggle\FormWizardBundle\Processing\Application\Monitoring\SignalStatus;

/**
 * Warns about recent payments that stay open, which usually means the provider's webhook did not arrive.
 *
 * @internal
 */
final readonly class OpenPaymentsSignalProvider implements ProcessingSignalProviderInterface
{
    public const string OPEN_PAYMENTS = 'open_payments';

    /**
     * Mollie expires most unpaid payments within an hour and reports it by webhook.
     */
    public const int OPEN_PAYMENT_AFTER_MINUTES = 60;

    public const int OPEN_PAYMENT_WINDOW_DAYS = 7;

    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
    ) {
    }

    #[\Override]
    public function signals(\DateTimeImmutable $now): array
    {
        $open = $this->payments->countOpen(
            $now->modify(\sprintf('-%d days', self::OPEN_PAYMENT_WINDOW_DAYS)),
            $now->modify(\sprintf('-%d minutes', self::OPEN_PAYMENT_AFTER_MINUTES)),
        );

        return [new Signal(self::OPEN_PAYMENTS, ProcessingHealth::countStatus($open, SignalStatus::Warning), $open)];
    }

    #[\Override]
    public function thresholds(): array
    {
        return [
            'openPaymentMinutes' => self::OPEN_PAYMENT_AFTER_MINUTES,
            'openPaymentDays' => self::OPEN_PAYMENT_WINDOW_DAYS,
        ];
    }
}
