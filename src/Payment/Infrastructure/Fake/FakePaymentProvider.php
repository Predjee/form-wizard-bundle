<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Infrastructure\Fake;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Payment\Application\PaymentProviderInterface;
use Yiggle\Hive\Payment\Application\ProviderRefund;
use Yiggle\Hive\Payment\Application\RefundingPaymentProviderInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Shared\Domain\Money\Money;

/**
 * Payment provider for local development and CI: a page with "Paid", "Cancelled" and "Failed" buttons
 * replaces the checkout, and the choice runs through the normal webhook processing. Refunds go through at once.
 * Only registered when `yiggle_hive.commerce.payment.fake.enabled` is on (by default in debug mode).
 *
 * @internal
 */
final readonly class FakePaymentProvider implements PaymentProviderInterface, RefundingPaymentProviderInterface
{
    public const string ALIAS = 'fake';

    public const array OUTCOMES = [
        'paid' => PaymentStatus::Completed,
        'cancelled' => PaymentStatus::Cancelled,
        'failed' => PaymentStatus::Failed,
    ];

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private UriSigner $uriSigner,
        private CacheItemPoolInterface $statuses,
    ) {
    }

    #[\Override]
    public function isEnabled(): bool
    {
        return true;
    }

    #[\Override]
    public function startPayment(SubmissionPaymentInterface $payment): ?string
    {
        if ($payment->getAmountMinor() <= 0) {
            return null;
        }

        $reference = 'fake_' . bin2hex(random_bytes(12));
        $payment->recordCheckout($reference);

        return $this->uriSigner->sign(
            $this->urlGenerator->generate('hive_fake_payment', [
                'reference' => $reference,
            ], UrlGeneratorInterface::ABSOLUTE_URL),
            new \DateInterval('PT24H'),
        );
    }

    #[\Override]
    public function fetchStatus(string $transactionId): PaymentStatus
    {
        $item = $this->statuses->getItem($this->key($transactionId));
        $status = $item->isHit() ? $item->get() : null;

        return \is_string($status) ? (PaymentStatus::tryFrom($status) ?? PaymentStatus::Open) : PaymentStatus::Open;
    }

    /**
     * The reference follows from the idempotency key, so a retried refund is the same refund.
     */
    #[\Override]
    public function refund(SubmissionPaymentInterface $payment, Money $amount, string $idempotencyKey): ProviderRefund
    {
        if ($payment->getProviderReference() === null || $amount->minor <= 0 || $amount->minor > $payment->getAmountMinor()) {
            throw new \RuntimeException('The fake provider refuses this refund.');
        }

        return new ProviderRefund('fake_refund_' . hash('xxh128', $payment->getId() . '|' . $idempotencyKey), RefundStatus::Refunded);
    }

    #[\Override]
    public function fetchRefundStatus(SubmissionPaymentInterface $payment, string $refundReference): RefundStatus
    {
        return RefundStatus::Refunded;
    }

    public function choose(string $transactionId, PaymentStatus $status): void
    {
        $item = $this->statuses->getItem($this->key($transactionId));
        $item->set($status->value);
        $item->expiresAfter(86_400);
        $this->statuses->save($item);
    }

    private function key(string $transactionId): string
    {
        return 'yiggle_hive.fake_payment.' . hash('xxh128', $transactionId);
    }
}
