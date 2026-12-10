<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Payment;

use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Payment\Application\PaymentProviderInterface;
use Yiggle\Hive\Payment\Application\ProviderRefund;
use Yiggle\Hive\Payment\Application\RefundingPaymentProviderInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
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
     * @var list<array{int, string}> amount in cents and idempotency key
     */
    public array $refunds = [];

    public function isEnabled(): bool
    {
        return true;
    }

    public function startPayment(SubmissionPayment $payment): ?string
    {
        return null;
    }

    public function fetchStatus(string $transactionId): PaymentStatus
    {
        return PaymentStatus::Completed;
    }

    public function refund(SubmissionPayment $payment, Money $amount, string $idempotencyKey): ProviderRefund
    {
        if ($this->unreachable) {
            throw new \RuntimeException('The provider cannot be reached.');
        }
        $this->refunds[] = [$amount->cents, $idempotencyKey];

        return new ProviderRefund('re_' . \count($this->refunds), $this->answer);
    }

    public function fetchRefundStatus(SubmissionPayment $payment, string $refundReference): RefundStatus
    {
        return $this->later;
    }
}
