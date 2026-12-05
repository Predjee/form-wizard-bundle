<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\ProviderRefund;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\RefundingPaymentProviderInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\RefundStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Shared\Domain\Money\Money;

/**
 * Payment provider for local development and CI: a page with "Paid", "Cancelled" and "Failed" buttons
 * replaces the checkout, and the choice runs through the normal webhook processing. Refunds go through at once.
 * Only registered when `yiggle_form_wizard.commerce.payment.fake.enabled` is on (by default in debug mode).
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
    public function startPayment(SubmissionPayment $payment): ?string
    {
        if ($payment->getAmountCents() <= 0) {
            return null;
        }

        $reference = 'fake_' . bin2hex(random_bytes(12));
        $payment->setProviderReference($reference);

        return $this->uriSigner->sign(
            $this->urlGenerator->generate('fw_fake_payment', [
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
    public function refund(SubmissionPayment $payment, Money $amount, string $idempotencyKey): ProviderRefund
    {
        if ($payment->getProviderReference() === null || $amount->cents <= 0 || $amount->cents > $payment->getAmountCents()) {
            throw new \RuntimeException('The fake provider refuses this refund.');
        }

        return new ProviderRefund('fake_refund_' . hash('xxh128', $payment->getId() . '|' . $idempotencyKey), RefundStatus::Refunded);
    }

    #[\Override]
    public function fetchRefundStatus(SubmissionPayment $payment, string $refundReference): RefundStatus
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
        return 'yiggle_form_wizard.fake_payment.' . hash('xxh128', $transactionId);
    }
}
