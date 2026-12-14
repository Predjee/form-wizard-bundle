<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Shared\Domain\Money\Money;

/**
 * A refund as hosts read it. Its changes are the bundle's own; only the
 * bundle implements this interface, so a minor release may add methods.
 *
 * @phpstan-type RefundLine array{line: int, quantity: int, grossMinor: int, taxMinor: int}
 *
 * @api
 * @experimental
 * @use-only
 */
interface RefundInterface
{
    public function getId(): string;

    public function getOrder(): OrderInterface;

    public function getPayment(): SubmissionPaymentInterface;

    /**
     * The refund's number within its order: 1 for the first refund, 2 for the second.
     */
    public function getSequence(): int;

    public function getIdempotencyKey(): string;

    /**
     * Whether the refund was made at the payment provider itself, outside the admin.
     */
    public function isMadeAtProvider(): bool;

    /**
     * Whether the refund sends back a payment the order does not keep, instead of some of the order's lines.
     */
    public function isOfExtraPayment(): bool;

    public function getAmount(): Money;

    public function getAmountMinor(): int;

    /**
     * The refunded quantity and amounts per order line id.
     *
     * @return list<RefundLine>
     */
    public function getLines(): array;

    /**
     * The refunded quantity per order line id.
     *
     * @return array<int, int>
     */
    public function getQuantities(): array;

    public function getStatus(): RefundStatus;

    public function getProviderReference(): ?string;

    public function getRequestedAt(): \DateTimeImmutable;

    public function getSettledAt(): ?\DateTimeImmutable;
}
