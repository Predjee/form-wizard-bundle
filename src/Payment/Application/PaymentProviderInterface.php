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
     * Null when this payment cannot be paid here, for example an amount of 0.
     */
    public function startPayment(SubmissionPaymentInterface $payment): ?ProviderCheckout;

    /**
     * A partial refund leaves the status `Completed`; only a full refund is `Refunded`.
     *
     * @throws \RuntimeException when the provider cannot be reached; never guess a status
     */
    public function fetchPayment(string $transactionId): ProviderPayment;
}
