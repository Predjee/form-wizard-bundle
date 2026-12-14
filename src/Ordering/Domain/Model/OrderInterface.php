<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Shared\Domain\Money\Money;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;

/**
 * An order as hosts read it. Its changes are the bundle's own and
 * `@internal`; only the bundle implements this interface, so a minor release may add methods.
 *
 * @api
 * @experimental
 * @use-only
 */
interface OrderInterface
{
    public function getId(): string;

    public function getSubmission(): SubmissionInterface;

    /**
     * The customer's country and business details the VAT of the lines was decided on.
     */
    public function getCustomer(): CustomerTaxProfile;

    public function getCurrency(): string;

    /**
     * The sum of the lines' gross amounts.
     */
    public function getTotal(): Money;

    public function getState(): OrderState;

    public function getPlacedAt(): \DateTimeImmutable;

    public function getPaidAt(): ?\DateTimeImmutable;

    public function getCancelledAt(): ?\DateTimeImmutable;

    /**
     * When the order last moved to partially refunded or refunded.
     */
    public function getRefundedAt(): ?\DateTimeImmutable;

    /**
     * When the customer's bank took the payment back.
     */
    public function getChargedBackAt(): ?\DateTimeImmutable;

    /**
     * @return list<OrderLineInterface> in receipt order
     */
    public function getLines(): array;

    /**
     * Whether this attempt's money is the money the order keeps: the attempt that paid it.
     */
    public function keeps(SubmissionPaymentInterface $payment): bool;

    /**
     * A completed attempt pays the order, also after an earlier attempt cancelled it: the customer may retry. It does
     * not pay an order that is paid already or whose registration was cancelled; that money is extra and the order
     * does not keep it. A failed, expired or cancelled latest attempt cancels an order that is not paid. A chargeback
     * of the kept payment ends the order, also a partially or fully refunded one.
     *
     * @return bool whether the state changed
     *
     * @internal driven by the bundle's payment processing
     */
    public function followPayment(SubmissionPaymentInterface $payment, bool $latestAttempt, \DateTimeImmutable $at): bool;

    /**
     * A paid order is partially refunded once some of its money went back, and refunded once all of it did.
     *
     * @return bool whether the state changed
     *
     * @internal driven by the bundle's refund service
     */
    public function followRefunds(int $refundedMinor, \DateTimeImmutable $at): bool;
}
