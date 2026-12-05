<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Refund;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\OrderRefunds;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\RefundNotPossible;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\OrderRefundedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderState;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\RefundStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryRefunds;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemorySubmissionPayments;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\RecordingRefundProvider;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\RefundFixtures;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Payment\TestPaymentProvider;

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

        self::assertSame(1900, $rest->getAmountCents());
        self::assertSame(2, $rest->getSequence());
        self::assertSame(OrderState::Refunded, $this->order->getState());
        self::assertSame(PaymentStatus::Refunded, $this->payment->getStatus());
        self::assertFalse($refunds->canRefund($this->order));
        self::assertSame([[900, 'dialog-1'], [1900, 'dialog-2']], $this->provider->refunds);
        self::assertSame([$first, $rest], array_map(static fn (OrderRefundedEvent $event): ?Refund => $event->refund, $this->events));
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
        self::assertSame(2800, $refunds->refund($this->order, null, 'dialog-2')->getAmountCents());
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
        self::assertSame(1900, $rest->getAmountCents());
        self::assertSame(OrderState::Refunded, $this->order->getState());
        self::assertNull($refunds->recordProviderRefund($this->order, $this->payment));
        self::assertCount(1, $this->provider->refunds);
    }

    private function service(?PaymentProviderInterface $provider = null): OrderRefunds
    {
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider ?? $this->provider);
        $events = new EventDispatcher();
        $events->addListener(OrderRefundedEvent::class, function (OrderRefundedEvent $event): void {
            $this->events[] = $event;
        });

        return new OrderRefunds($this->refunds, InMemorySubmissionPayments::with($this->payment), $registry, $events, new MockClock('2027-03-02 09:00'));
    }
}
