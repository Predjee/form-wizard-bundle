<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Shared\Domain\Money\Money;

/**
 * The admin only offers a refund when the paid payment's provider implements it.
 *
 * @api
 */
interface RefundingPaymentProviderInterface
{
    /**
     * A retry of the same refund sends the same idempotency key; pass it on, so a retry never refunds twice.
     *
     * @throws \RuntimeException when the provider cannot be reached or refuses the refund
     */
    public function refund(SubmissionPaymentInterface $payment, Money $amount, string $idempotencyKey): ProviderRefund;

    /**
     * @throws \RuntimeException when the provider cannot be reached
     */
    public function fetchRefundStatus(SubmissionPaymentInterface $payment, string $refundReference): RefundStatus;
}
