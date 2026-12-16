<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Payment;

use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Payment\Application\PaymentProviderInterface;
use Yiggle\Hive\Payment\Application\ProviderCheckout;
use Yiggle\Hive\Payment\Application\ProviderPayment;
use Yiggle\Hive\Payment\Application\ProviderRefund;
use Yiggle\Hive\Payment\Application\RefundingPaymentProviderInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Shared\Domain\Money\Money;

/**
 * Records every refund it is asked for; answers with `$answer`, or fails while `$unreachable` is set.
 */
final class RecordingRefundProvider implements PaymentProviderInterface, RefundingPaymentProviderInterface
{
    public RefundStatus $answer = RefundStatus::Refunded;

    public RefundStatus $later = RefundStatus::Refunded;

    public bool $unreachable = false;

    /**
     * @var list<array{int, string}> amount in minor units and idempotency key
     */
    public array $refunds = [];

    public function isEnabled(): bool
    {
        return true;
    }

    public function startPayment(SubmissionPaymentInterface $payment): ?ProviderCheckout
    {
        return null;
    }

    public function fetchPayment(string $transactionId): ProviderPayment
    {
        return new ProviderPayment(PaymentStatus::Completed);
    }

    public function refund(SubmissionPaymentInterface $payment, Money $amount, string $idempotencyKey): ProviderRefund
    {
        if ($this->unreachable) {
            throw new \RuntimeException('The provider cannot be reached.');
        }
        $this->refunds[] = [$amount->minor, $idempotencyKey];

        return new ProviderRefund('re_' . \count($this->refunds), $this->answer);
    }

    public function fetchRefundStatus(SubmissionPaymentInterface $payment, string $refundReference): RefundStatus
    {
        return $this->later;
    }
}
