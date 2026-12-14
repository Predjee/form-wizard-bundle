<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Application\Refund;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Yiggle\Hive\Ordering\Application\Refund\OrderRefunds;
use Yiggle\Hive\Ordering\Application\Refund\RefundNotPossible;
use Yiggle\Hive\Ordering\Domain\Event\OrderRefundedEvent;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderState;
use Yiggle\Hive\Ordering\Domain\Model\RefundInterface;
use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Payment\Application\PaymentProviderInterface;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistryInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Support\Kernel\Payment\TestPaymentProvider;
use Yiggle\Hive\Tests\Support\Ordering\InMemoryRefunds;
use Yiggle\Hive\Tests\Support\Ordering\RefundFixtures;
use Yiggle\Hive\Tests\Support\Payment\InMemorySubmissionPayments;
use Yiggle\Hive\Tests\Support\Payment\RecordingRefundProvider;

final class OrderRefundsTest extends TestCase
{
    private Order $order;

    private SubmissionPayment $payment;

    private RecordingRefundProvider $provider;

    private InMemoryRefunds $refunds;

    /**
     * @var list<OrderRefundedEvent>
     */
    private array $events = [];

    protected function setUp(): void
    {
        [$this->order, $this->payment] = RefundFixtures::paidOrder();
        $this->provider = new RecordingRefundProvider();
        $this->refunds = new InMemoryRefunds();
    }

    public function testAPartialThenAFullRefundMoveTheOrderAndThePayment(): void
    {
        $refunds = $this->service();

        $first = $refunds->refund($this->order, [
            RefundFixtures::TICKETS => 1,
        ], 'dialog-1');

        self::assertSame(RefundStatus::Refunded, $first->getStatus());
        self::assertSame('re_1', $first->getProviderReference());
        self::assertSame(OrderState::PartiallyRefunded, $this->order->getState());
        self::assertSame(PaymentStatus::Completed, $this->payment->getStatus());
        self::assertTrue($refunds->canRefund($this->order));

        $rest = $refunds->refund($this->order, null, 'dialog-2');

        self::assertSame(1900, $rest->getAmountMinor());
        self::assertSame(2, $rest->getSequence());
        self::assertSame(OrderState::Refunded, $this->order->getState());
        self::assertSame(PaymentStatus::Refunded, $this->payment->getStatus());
        self::assertFalse($refunds->canRefund($this->order));
        self::assertSame([[900, 'dialog-1'], [1900, 'dialog-2']], $this->provider->refunds);
        self::assertSame([$first, $rest], array_map(static fn (OrderRefundedEvent $event): ?RefundInterface => $event->refund, $this->events));
    }

    public function testTheSameDialogRefundsOnce(): void
    {
        $refunds = $this->service();

        $first = $refunds->refund($this->order, null, 'dialog');
        $again = $refunds->refund($this->order, null, 'dialog');

        self::assertSame($first, $again);
        self::assertCount(1, $this->provider->refunds);
        self::assertCount(1, $this->events);
    }

    public function testMoreThanWasPaidIsRefusedWithoutAskingTheProvider(): void
    {
        $refunds = $this->service();
        $refunds->refund($this->order, [
            RefundFixtures::BOOK => 1,
        ], 'dialog-1');

        try {
            $refunds->refund($this->order, [
                RefundFixtures::BOOK => 1,
            ], 'dialog-2');
            self::fail('A second refund of the book was accepted.');
        } catch (RefundNotPossible $refusal) {
            self::assertSame(RefundNotPossible::MORE_THAN_LEFT, $refusal->reason);
        }
        self::assertCount(1, $this->provider->refunds);
    }

    public function testAProviderThatCannotRefundHidesTheRefund(): void
    {
        $refunds = $this->service(new TestPaymentProvider());

        self::assertFalse($refunds->canRefund($this->order));
        $this->expectExceptionObject(RefundNotPossible::because(RefundNotPossible::PROVIDER_CANNOT_REFUND));
        $refunds->refund($this->order, null, 'dialog');
    }

    public function testAnUnpaidOrderOffersNoRefund(): void
    {
        [$unpaid] = RefundFixtures::paidOrder();
        new \ReflectionProperty($unpaid, 'state')->setValue($unpaid, OrderState::Placed);

        self::assertFalse($this->service()->canRefund($unpaid));
    }

    public function testAnUnreachableProviderLeavesTheRefundPendingAndSyncSendsItAgain(): void
    {
        $refunds = $this->service();
        $this->provider->unreachable = true;

        try {
            $refunds->refund($this->order, null, 'dialog');
            self::fail('The refund did not report the unreachable provider.');
        } catch (RefundNotPossible $refusal) {
            self::assertSame(RefundNotPossible::PROVIDER_FAILED, $refusal->reason);
        }
        $pending = $this->refunds->refunds[0];
        self::assertSame(RefundStatus::Pending, $pending->getStatus());
        self::assertNull($pending->getProviderReference());
        self::assertFalse($refunds->canRefund($this->order));

        $this->provider->unreachable = false;
        $refunds->sync($this->order);

        self::assertSame(RefundStatus::Refunded, $pending->getStatus());
        self::assertSame([[2800, 'dialog']], $this->provider->refunds);
        self::assertSame(OrderState::Refunded, $this->order->getState());
    }

    public function testAPendingRefundSettlesWhenTheProviderReportsIt(): void
    {
        $refunds = $this->service();
        $this->provider->answer = RefundStatus::Pending;

        $refund = $refunds->refund($this->order, [
            RefundFixtures::TICKETS => 2,
        ], 'dialog');

        self::assertSame(OrderState::Paid, $this->order->getState());
        self::assertSame([], $this->events);

        $refunds->sync($this->order);

        self::assertSame(RefundStatus::Refunded, $refund->getStatus());
        self::assertSame(OrderState::PartiallyRefunded, $this->order->getState());
        self::assertCount(1, $this->events);
    }

    public function testAFailedRefundGivesTheMoneyBackToRefund(): void
    {
        $refunds = $this->service();
        $this->provider->answer = RefundStatus::Failed;

        $refunds->refund($this->order, null, 'dialog-1');

        self::assertSame(OrderState::Paid, $this->order->getState());
        self::assertTrue($refunds->canRefund($this->order));
        $this->provider->answer = RefundStatus::Refunded;
        self::assertSame(2800, $refunds->refund($this->order, null, 'dialog-2')->getAmountMinor());
    }

    public function testAFullRefundInTheProviderDashboardRecordsWhatIsLeft(): void
    {
        $refunds = $this->service();
        $refunds->refund($this->order, [
            RefundFixtures::TICKETS => 1,
        ], 'dialog');

        $rest = $refunds->recordProviderRefund($this->order, $this->payment);

        self::assertNotNull($rest);
        self::assertTrue($rest->isMadeAtProvider());
        self::assertSame(1900, $rest->getAmountMinor());
        self::assertSame(OrderState::Refunded, $this->order->getState());
        self::assertNull($refunds->recordProviderRefund($this->order, $this->payment));
        self::assertCount(1, $this->provider->refunds);
    }

    public function testAnExtraPaymentGoesBackInFullWithoutTouchingTheOrder(): void
    {
        $extra = $this->extraPayment();
        $refunds = $this->service(payments: [$this->payment, $extra]);

        $refund = $refunds->refundExtraPayment($this->order, $extra, 'extra-dialog');

        self::assertTrue($refund->isOfExtraPayment());
        self::assertSame(2800, $refund->getAmountMinor());
        self::assertSame(PaymentStatus::Refunded, $extra->getStatus());
        self::assertSame(PaymentStatus::Completed, $this->payment->getStatus());
        self::assertSame(OrderState::Paid, $this->order->getState());
        self::assertSame([], $this->events);
        self::assertSame(2800, $refunds->preview($this->order, null)->amount->minor);
        self::assertSame($this->payment, $refunds->refund($this->order, null, 'order-dialog')->getPayment());
        self::assertSame([[2800, 'extra-dialog'], [2800, 'order-dialog']], $this->provider->refunds);
    }

    public function testAnExtraPaymentGoesBackOnce(): void
    {
        $extra = $this->extraPayment();
        $refunds = $this->service(payments: [$this->payment, $extra]);
        $this->provider->answer = RefundStatus::Pending;
        $refunds->refundExtraPayment($this->order, $extra, 'extra-dialog');

        $this->expectExceptionObject(RefundNotPossible::because(RefundNotPossible::NOT_EXTRA));
        $refunds->refundExtraPayment($this->order, $extra, 'another-dialog');
    }

    public function testThePaymentTheOrderKeepsIsNotExtra(): void
    {
        $this->expectExceptionObject(RefundNotPossible::because(RefundNotPossible::NOT_EXTRA));
        $this->service()->refundExtraPayment($this->order, $this->payment, 'extra-dialog');
    }

    private function extraPayment(): SubmissionPayment
    {
        $extra = new SubmissionPayment(Submission::of($this->payment->getSubmission()), 2800, 'EUR', 'test');
        $extra->transitionTo(PaymentStatus::Completed);
        self::assertFalse($this->order->followPayment($extra, true, new \DateTimeImmutable()));

        return $extra;
    }

    /**
     * @param list<SubmissionPayment>|null $payments
     */
    private function service(?PaymentProviderInterface $provider = null, ?array $payments = null): OrderRefunds
    {
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider ?? $this->provider);
        $events = new EventDispatcher();
        $events->addListener(OrderRefundedEvent::class, function (OrderRefundedEvent $event): void {
            $this->events[] = $event;
        });

        return new OrderRefunds($this->refunds, InMemorySubmissionPayments::with(...($payments ?? [$this->payment])), $registry, $events, new MockClock('2027-03-02 09:00'));
    }
}
