<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Kernel\Payment;

use Yiggle\Hive\Payment\Application\PaymentProviderInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;

final class TestPaymentProvider implements PaymentProviderInterface
{
    public PaymentStatus $status = PaymentStatus::Pending;

    public bool $failStart = false;

    public bool $failFetch = false;

    /**
     * @var list<string>
     */
    public array $startedSubmissions = [];

    public function isEnabled(): bool
    {
        return true;
    }

    public function startPayment(SubmissionPaymentInterface $payment): string
    {
        $this->startedSubmissions[] = $payment->getSubmission()->getUuid();
        if ($this->failStart) {
            throw new \RuntimeException('Test payment failure.');
        }

        $payment->recordCheckout('transaction-' . count($this->startedSubmissions));
        $this->status = PaymentStatus::Open;

        return 'https://payments.example/checkout';
    }

    public function fetchStatus(string $transactionId): PaymentStatus
    {
        if ($this->failFetch) {
            throw new \RuntimeException('Test provider outage.');
        }

        return $this->status;
    }
}
