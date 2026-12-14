<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Model;

use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * A payment attempt as hosts read it. A payment provider only records its checkout; every other change is the
 * bundle's own. Only the bundle implements this interface, so a minor release may add methods.
 *
 * @api
 * @experimental
 * @use-only
 */
interface SubmissionPaymentInterface
{
    public function getId(): string;

    public function getSubmission(): SubmissionInterface;

    public function getAmountMinor(): int;

    public function getAmount(): string;

    public function getCurrency(): string;

    public function getProvider(): string;

    public function getProviderReference(): ?string;

    /**
     * The provider started the payment under its own reference; the customer pays at the checkout URL, if any.
     */
    public function recordCheckout(string $providerReference, ?string $checkoutUrl = null): static;

    public function getStatus(): PaymentStatus;

    public function getReturnUrl(): ?string;

    public function getCreatedAt(): \DateTimeImmutable;

    public function getStartedAt(): ?\DateTimeImmutable;

    public function getPaidAt(): ?\DateTimeImmutable;

    public function getRefundedAt(): ?\DateTimeImmutable;

    /**
     * How much of the payment the customer's bank took back; 0 without a chargeback.
     */
    public function getChargedBackMinor(): int;

    public function getChargedBackAt(): ?\DateTimeImmutable;
}
