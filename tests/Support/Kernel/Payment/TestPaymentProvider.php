<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Kernel\Payment;

use Yiggle\Hive\Payment\Application\PaymentProviderInterface;
use Yiggle\Hive\Payment\Application\ProviderCheckout;
use Yiggle\Hive\Payment\Application\ProviderPayment;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;

final class TestPaymentProvider implements PaymentProviderInterface
{
    public PaymentStatus $status = PaymentStatus::Pending;

    public int $refundedMinor = 0;

    public int $chargedBackMinor = 0;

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

    public function startPayment(SubmissionPaymentInterface $payment): ProviderCheckout
    {
        $this->startedSubmissions[] = $payment->getSubmission()->getUuid();
        if ($this->failStart) {
            throw new \RuntimeException('Test payment failure.');
        }

        $this->status = PaymentStatus::Open;

        return new ProviderCheckout('transaction-' . count($this->startedSubmissions), 'https://payments.example/checkout');
    }

    public function fetchPayment(string $transactionId): ProviderPayment
    {
        if ($this->failFetch) {
            throw new \RuntimeException('Test provider outage.');
        }

        // A provider reports a chargeback as an amount on a paid payment.
        if ($this->status === PaymentStatus::ChargedBack) {
            return new ProviderPayment(PaymentStatus::Completed, $this->refundedMinor, max($this->chargedBackMinor, 1));
        }

        return new ProviderPayment($this->status, $this->refundedMinor, $this->chargedBackMinor);
    }
}
