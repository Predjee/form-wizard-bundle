<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Infrastructure\Fake;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Payment\Application\PaymentProviderInterface;
use Yiggle\Hive\Payment\Application\ProviderCheckout;
use Yiggle\Hive\Payment\Application\ProviderPayment;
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
    public function startPayment(SubmissionPaymentInterface $payment): ?ProviderCheckout
    {
        if ($payment->getAmountMinor() <= 0) {
            return null;
        }

        $reference = 'fake_' . bin2hex(random_bytes(12));

        return new ProviderCheckout($reference, $this->uriSigner->sign(
            $this->urlGenerator->generate('hive_fake_payment', [
                'reference' => $reference,
            ], UrlGeneratorInterface::ABSOLUTE_URL),
            new \DateInterval('PT24H'),
        ));
    }

    #[\Override]
    public function fetchPayment(string $transactionId): ProviderPayment
    {
        $item = $this->statuses->getItem($this->key($transactionId));
        $stored = $item->isHit() ? $item->get() : null;
        if (! \is_array($stored) || ! \is_string($stored['status'] ?? null)) {
            return new ProviderPayment(PaymentStatus::Open);
        }

        return new ProviderPayment(
            PaymentStatus::tryFrom($stored['status']) ?? PaymentStatus::Open,
            \is_int($stored['refunded'] ?? null) ? $stored['refunded'] : 0,
            \is_int($stored['chargedBack'] ?? null) ? $stored['chargedBack'] : 0,
        );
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
        $this->report($transactionId, new ProviderPayment($status));
    }

    /**
     * Plays the provider's side, for example a refund or a chargeback made in the provider's dashboard.
     */
    public function report(string $transactionId, ProviderPayment $payment): void
    {
        $item = $this->statuses->getItem($this->key($transactionId));
        $item->set([
            'status' => $payment->status->value,
            'refunded' => $payment->refundedMinor,
            'chargedBack' => $payment->chargedBackMinor,
        ]);
        $item->expiresAfter(86_400);
        $this->statuses->save($item);
    }

    private function key(string $transactionId): string
    {
        return 'yiggle_hive.fake_payment.' . hash('xxh128', $transactionId);
    }
}
