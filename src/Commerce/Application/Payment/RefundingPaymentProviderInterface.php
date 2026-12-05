<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Payment;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\RefundStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Shared\Domain\Money\Money;

/**
 * A payment provider that can send money back. Implement it next to {@see PaymentProviderInterface}; the admin only
 * offers a refund when the paid payment's provider implements it.
 *
 * @api
 */
interface RefundingPaymentProviderInterface
{
    /**
     * Refunds part or all of a completed payment. The bundle sends the same idempotency key again when it retries the
     * same refund; pass it on to the provider, so a retry never refunds twice.
     *
     * @throws \RuntimeException when the provider cannot be reached or refuses the refund
     */
    public function refund(SubmissionPayment $payment, Money $amount, string $idempotencyKey): ProviderRefund;

    /**
     * @throws \RuntimeException when the provider cannot be reached
     */
    public function fetchRefundStatus(SubmissionPayment $payment, string $refundReference): RefundStatus;
}
