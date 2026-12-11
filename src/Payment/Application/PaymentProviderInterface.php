<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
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

    public function fetchStatus(string $transactionId): PaymentStatus;
}
