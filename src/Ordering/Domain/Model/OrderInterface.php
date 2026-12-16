<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Shared\Domain\Money\Money;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;

/**
 * Only the bundle implements this interface, so a minor release may add methods.
 *
 * @api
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
     * When it last moved to partially refunded or refunded.
     */
    public function getRefundedAt(): ?\DateTimeImmutable;

    public function getChargedBackAt(): ?\DateTimeImmutable;

    /**
     * @return list<OrderLineInterface> in receipt order
     */
    public function getLines(): array;

    /**
     * The attempt that paid it.
     */
    public function keeps(SubmissionPaymentInterface $payment): bool;
}
