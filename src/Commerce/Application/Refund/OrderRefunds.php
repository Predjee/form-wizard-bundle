<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Refund;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\RefundingPaymentProviderInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\OrderRefundedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderState;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\RefundStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\RefundRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;

/**
 * Refunds orders at their payment provider. The amount always comes from the order lines (RefundCalculator); a
 * refund is reserved under the order lock before the provider is called, so parallel requests never send the same
 * money back twice, and the idempotency key makes a repeated request return the refund it already made.
 *
 * @internal
 */
final readonly class OrderRefunds
{
    private const int MAX_KEY_LENGTH = 64;

    public function __construct(
        private RefundRepositoryInterface $refunds,
        private SubmissionPaymentRepositoryInterface $payments,
        private PaymentProviderRegistryInterface $providers,
        private EventDispatcherInterface $events,
        private ClockInterface $clock,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * Whether money of the order can be sent back from the admin: it is paid, something is left and its payment
     * provider can refund.
     */
    public function canRefund(Order $order): bool
    {
        $payment = $this->paidPayment($order);

        return $order->getState()->hasRefundableMoney()
            && $payment !== null
            && $this->refundingProvider($payment) !== null
            && RefundCalculator::leftCents($order, $this->refunds->forOrder($order)) > 0;
    }

    /**
     * What refunding the selection would send back, without refunding anything.
     *
     * @param array<int, int>|null $selection quantity per order line id; null for everything that is left
     *
     * @throws RefundNotPossible
     */
    public function preview(Order $order, ?array $selection): RefundPlan
    {
        return RefundCalculator::plan($order, $this->refunds->forOrder($order), $selection);
    }

    /**
     * @param array<int, int>|null $selection quantity per order line id; null for everything that is left
     *
     * @throws RefundNotPossible
     */
    public function refund(Order $order, ?array $selection, string $idempotencyKey, bool $releasePlaces = false): Refund
    {
        if ($idempotencyKey === '' || \strlen($idempotencyKey) > self::MAX_KEY_LENGTH || str_starts_with($idempotencyKey, Refund::PROVIDER_KEY_PREFIX)) {
            throw new \InvalidArgumentException('A refund needs an idempotency key of at most 64 characters.');
        }
        $payment = $this->paidPayment($order) ?? throw RefundNotPossible::because(RefundNotPossible::NOT_PAID);
        $provider = $this->refundingProvider($payment) ?? throw RefundNotPossible::because(RefundNotPossible::PROVIDER_CANNOT_REFUND);

        $refund = $this->refunds->reserve($order, $idempotencyKey, fn (array $earlier): Refund => $this->newRefund($order, $payment, $earlier, $selection, $idempotencyKey, $releasePlaces));
        if ($refund->getProviderReference() === null && ! $refund->getStatus()->isFinal()) {
            $this->send($refund, $provider);
        }

        return $refund;
    }

    /**
     * Asks the provider about the order's pending refunds, and sends again the ones it never received.
     */
    public function sync(Order $order): void
    {
        foreach ($this->refunds->forOrder($order) as $refund) {
            if ($refund->getStatus()->isFinal()) {
                continue;
            }
            $provider = $this->refundingProvider($refund->getPayment());
            if ($provider === null) {
                continue;
            }
            try {
                $reference = $refund->getProviderReference();
                if ($reference === null) {
                    $this->send($refund, $provider);
                } else {
                    $this->settle($refund, $provider->fetchRefundStatus($refund->getPayment(), $reference), null);
                }
            } catch (\Throwable $exception) {
                $this->logger->warning('Form wizard: the status of refund {refund} could not be refreshed.', [
                    'refund' => $refund->getId(),
                    'exception' => $exception,
                ]);
            }
        }
    }

    /**
     * Records a full refund made at the payment provider itself, for whatever the admin did not refund already.
     */
    public function recordProviderRefund(Order $order, SubmissionPayment $payment): ?Refund
    {
        $this->sync($order);
        if (RefundCalculator::leftCents($order, $this->refunds->forOrder($order)) <= 0 || ! $order->getState()->hasRefundableMoney()) {
            return null;
        }

        $key = Refund::PROVIDER_KEY_PREFIX . $payment->getId();
        $refund = $this->refunds->reserve($order, $key, fn (array $earlier): Refund => $this->newRefund($order, $payment, $earlier, null, $key));
        $this->settle($refund, RefundStatus::Refunded, null);

        return $refund;
    }

    /**
     * @param list<Refund>         $earlier
     * @param array<int, int>|null $selection
     */
    private function newRefund(Order $order, SubmissionPayment $payment, array $earlier, ?array $selection, string $key, bool $releasePlaces = false): Refund
    {
        $plan = RefundCalculator::plan($order, $earlier, $selection);

        return new Refund($order, $payment, \count($earlier) + 1, $key, $plan->amount->cents, $plan->lines, $this->clock->now(), $releasePlaces);
    }

    /**
     * A provider that cannot be reached leaves the refund pending without a reference; sync() or the same request
     * again sends it with the same idempotency key.
     *
     * @throws RefundNotPossible
     */
    private function send(Refund $refund, RefundingPaymentProviderInterface $provider): void
    {
        try {
            $answer = $provider->refund($refund->getPayment(), $refund->getAmount(), $refund->getIdempotencyKey());
        } catch (\Throwable $exception) {
            $this->logger->error('Form wizard: refund {refund} could not be sent to the payment provider.', [
                'refund' => $refund->getId(),
                'exception' => $exception,
            ]);

            throw RefundNotPossible::because(RefundNotPossible::PROVIDER_FAILED, $exception);
        }

        $this->settle($refund, $answer->status, $answer->reference);
    }

    private function settle(Refund $refund, RefundStatus $status, ?string $reference): void
    {
        $order = $refund->getOrder();
        // Read before the refund changes: reading refunds refreshes them from the database.
        $refundedBefore = $this->refundedCents($order, $refund);
        $changed = $refund->follow($status, $reference, $this->clock->now());
        if ($changed && $status === RefundStatus::Refunded) {
            $order->followRefunds($refundedBefore + $refund->getAmountCents(), $this->clock->now());
            if ($order->getState() === OrderState::Refunded) {
                $refund->getPayment()->transitionTo(PaymentStatus::Refunded, $this->clock->now());
            }
        }
        $this->refunds->save($refund);

        if ($changed && $status === RefundStatus::Refunded) {
            $this->events->dispatch(new OrderRefundedEvent($order, 'refund:' . $refund->getId(), $refund));
        }
        if ($changed && $status === RefundStatus::Failed) {
            $this->logger->warning('Form wizard: the payment provider did not make refund {refund}.', [
                'refund' => $refund->getId(),
            ]);
        }
    }

    private function refundedCents(Order $order, Refund $except): int
    {
        $cents = 0;
        foreach ($this->refunds->forOrder($order) as $refund) {
            if ($refund !== $except && $refund->getStatus() === RefundStatus::Refunded) {
                $cents += $refund->getAmountCents();
            }
        }

        return $cents;
    }

    private function paidPayment(Order $order): ?SubmissionPayment
    {
        $paid = null;
        foreach ($this->payments->paymentsOf($order->getSubmission()) as $payment) {
            if (\in_array($payment->getStatus(), [PaymentStatus::Completed, PaymentStatus::Refunded], true)) {
                $paid = $payment;
            }
        }

        return $paid;
    }

    private function refundingProvider(SubmissionPayment $payment): ?RefundingPaymentProviderInterface
    {
        try {
            $provider = $this->providers->get($payment->getProvider());
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $provider instanceof RefundingPaymentProviderInterface ? $provider : null;
    }
}
