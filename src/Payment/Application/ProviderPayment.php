<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;

/**
 * What the payment provider knows about a payment: its status and how much of it went back, by a refund or by a
 * chargeback the customer's bank made. Amounts are in minor units of the payment's currency.
 *
 * @api
 * @experimental
 */
final readonly class ProviderPayment
{
    public function __construct(
        public PaymentStatus $status,
        public int $refundedMinor = 0,
        public int $chargedBackMinor = 0,
    ) {
        if ($refundedMinor < 0 || $chargedBackMinor < 0) {
            throw new \InvalidArgumentException('Refunded and charged-back amounts cannot be negative.');
        }
        if ($status === PaymentStatus::ChargedBack) {
            throw new \InvalidArgumentException('A chargeback is reported as an amount, not as a status.');
        }
    }

    /**
     * The status the bundle follows: a paid payment the bank took back is charged back.
     */
    public function effectiveStatus(): PaymentStatus
    {
        $paid = \in_array($this->status, [PaymentStatus::Completed, PaymentStatus::Refunded], true);

        return $paid && $this->chargedBackMinor > 0 ? PaymentStatus::ChargedBack : $this->status;
    }
}
