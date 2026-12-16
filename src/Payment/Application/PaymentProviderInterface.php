<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;

/**
 * @api
 */
interface PaymentProviderInterface
{
    public function isEnabled(): bool;

    /**
     * Starts the attempt at the provider; the bundle stores the reference and sends the customer to the checkout URL.
     * Null when this payment cannot be paid here, for example an amount of 0.
     */
    public function startPayment(SubmissionPaymentInterface $payment): ?ProviderCheckout;

    /**
     * The payment as the provider knows it now: its status and how much went back by refunds and chargebacks. A
     * partial refund leaves the status `Completed`; only a full refund is `Refunded`.
     *
     * @throws \RuntimeException when the provider cannot be reached; never guess a status
     */
    public function fetchPayment(string $transactionId): ProviderPayment;
}
