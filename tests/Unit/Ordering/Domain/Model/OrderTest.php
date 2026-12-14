<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderLine;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineKind;
use Yiggle\Hive\Ordering\Domain\Model\OrderState;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Submission\Domain\Model\Submission;

final class OrderTest extends TestCase
{
    public function testTotalIsTheSumOfTheLines(): void
    {
        $order = $this->order();

        self::assertSame(750, $order->getTotal()->minor);
        self::assertSame('EUR', $order->getTotal()->currency);
        self::assertSame(OrderState::Placed, $order->getState());
    }

    public function testCompletedPaymentPaysTheOrderOnce(): void
    {
        $order = $this->order();
        $at = new \DateTimeImmutable('2026-12-04 12:00');

        self::assertTrue($order->followPayment(PaymentStatus::Completed, true, $at));
        self::assertFalse($order->followPayment(PaymentStatus::Completed, true, new \DateTimeImmutable()));
        self::assertSame(OrderState::Paid, $order->getState());
        self::assertSame($at, $order->getPaidAt());
    }

    public function testFailedLatestAttemptCancelsAndARetryStillPays(): void
    {
        $order = $this->order();

        self::assertFalse($order->followPayment(PaymentStatus::Failed, false, new \DateTimeImmutable()));
        self::assertSame(OrderState::Placed, $order->getState());
        self::assertTrue($order->followPayment(PaymentStatus::Expired, true, new \DateTimeImmutable()));
        self::assertSame(OrderState::Cancelled, $order->getState());
        self::assertTrue($order->followPayment(PaymentStatus::Completed, true, new \DateTimeImmutable()));
        self::assertSame(OrderState::Paid, $order->getState());
        self::assertFalse($order->followPayment(PaymentStatus::Cancelled, true, new \DateTimeImmutable()));
        self::assertSame(OrderState::Paid, $order->getState());
    }

    public function testStoredLinesNeverChange(): void
    {
        $order = $this->order();

        $this->expectException(\LogicException::class);
        $order->getLines()[0]->shareDiscount(10);
    }

    private function order(): Order
    {
        return new Order(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form()), 'eur', [
            new OrderLine(0, OrderLineKind::Item, 'Ticket', 2, 500, true, 1000, 0, 1000),
            new OrderLine(1, OrderLineKind::Discount, 'Discount', 1, -250, true, -250, 0, -250, sourceOption: 'CODE'),
        ], new \DateTimeImmutable());
    }

    public function testAChargebackEndsAPaidOrEvenARefundedOrder(): void
    {
        $order = $this->order();
        $at = new \DateTimeImmutable('2026-12-14 09:00');

        self::assertFalse($order->followPayment(PaymentStatus::ChargedBack, true, $at));
        self::assertSame(OrderState::Placed, $order->getState());

        $order->followPayment(PaymentStatus::Completed, true, $at);
        $order->followRefunds(750, $at);
        self::assertTrue($order->followPayment(PaymentStatus::ChargedBack, true, $at));
        self::assertSame(OrderState::ChargedBack, $order->getState());
        self::assertSame($at, $order->getChargedBackAt());
        self::assertFalse($order->getState()->hasRefundableMoney());
    }

    public function testMoneyReceivedTodayPaysThePlacedOrderOnceAtTheCurrentTime(): void
    {
        $order = $this->placedOn('2026-12-10 15:00');
        $now = new \DateTimeImmutable('2026-12-14 11:30');

        self::assertTrue($order->receivePayment(new \DateTimeImmutable('2026-12-14'), $now));
        self::assertFalse($order->receivePayment(new \DateTimeImmutable('2026-12-14'), $now));
        self::assertSame(OrderState::Paid, $order->getState());
        self::assertEquals($now, $order->getPaidAt());
    }

    public function testMoneyReceivedEarlierIsNeverPaidBeforeTheOrder(): void
    {
        $order = $this->placedOn('2026-12-10 15:00');

        $order->receivePayment(new \DateTimeImmutable('2026-12-10'), new \DateTimeImmutable('2026-12-14 11:30'));

        self::assertEquals(new \DateTimeImmutable('2026-12-10 15:00'), $order->getPaidAt());
    }

    public function testMoneyIsReceivedFromTheDayOfTheOrderUpToToday(): void
    {
        $order = $this->placedOn('2026-12-10 15:00');
        $now = new \DateTimeImmutable('2026-12-14 11:30');

        self::assertTrue($order->canReceivePaymentOn(new \DateTimeImmutable('2026-12-10'), $now));
        self::assertTrue($order->canReceivePaymentOn(new \DateTimeImmutable('2026-12-14 23:00'), $now));
        self::assertFalse($order->canReceivePaymentOn(new \DateTimeImmutable('2026-12-09'), $now));
        self::assertFalse($order->canReceivePaymentOn(new \DateTimeImmutable('2026-12-15'), $now));

        $this->expectException(\DomainException::class);
        $order->receivePayment(new \DateTimeImmutable('2026-12-15'), $now);
    }

    public function testAReceivedPaymentCanBeTakenBackOnce(): void
    {
        $order = $this->placedOn('2026-12-10 15:00');
        $order->receivePayment(new \DateTimeImmutable('2026-12-14'), new \DateTimeImmutable('2026-12-14 11:30'));

        self::assertTrue($order->undoReceivedPayment());
        self::assertFalse($order->undoReceivedPayment());
        self::assertSame(OrderState::Placed, $order->getState());
        self::assertNull($order->getPaidAt());
    }

    public function testOnlyAPaidOrderGivesItsPaymentBack(): void
    {
        $order = $this->placedOn('2026-12-10 15:00');
        $at = new \DateTimeImmutable('2026-12-14 09:00');
        $order->followPayment(PaymentStatus::Completed, true, $at);
        $order->followRefunds(250, $at);

        $this->expectException(\DomainException::class);
        $order->undoReceivedPayment();
    }

    private function placedOn(string $at): Order
    {
        return new Order(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form()), 'eur', [
            new OrderLine(0, OrderLineKind::Item, 'Ticket', 2, 500, true, 1000, 0, 1000),
        ], new \DateTimeImmutable($at));
    }
}
