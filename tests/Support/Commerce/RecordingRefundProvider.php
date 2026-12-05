<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Commerce;

use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\ProviderRefund;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\RefundingPaymentProviderInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\RefundStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Shared\Domain\Money\Money;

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
