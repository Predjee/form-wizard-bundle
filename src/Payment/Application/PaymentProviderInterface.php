<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;

/**
 * @api
 * @experimental
 */
interface PaymentProviderInterface
{
    public function isEnabled(): bool;

    /**
     * Starts the attempt at the provider and returns the checkout URL. Implementations store the provider's
     * transaction id with `$payment->recordCheckout()`, together with the checkout URL they send the customer to.
     */
    public function startPayment(SubmissionPaymentInterface $payment): ?string;

    /**
     * The payment as the provider knows it now: its status and how much went back by refunds and chargebacks. A
     * partial refund leaves the status `Completed`; only a full refund is `Refunded`.
     *
     * @throws \RuntimeException when the provider cannot be reached; never guess a status
     */
    public function fetchPayment(string $transactionId): ProviderPayment;
}
