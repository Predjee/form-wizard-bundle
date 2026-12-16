<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderLine;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineKind;
use Yiggle\Hive\Ordering\Domain\Model\OrderState;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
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

        $payment = $this->paymentAttempt($order, PaymentStatus::Completed);

        self::assertTrue($order->followPayment($payment, true, $at));
        self::assertFalse($order->followPayment($payment, true, new \DateTimeImmutable()));
        self::assertSame(OrderState::Paid, $order->getState());
        self::assertSame($at, $order->getPaidAt());
        self::assertTrue($order->keeps($payment));
    }

    public function testASecondCompletedAttemptIsExtraMoneyTheOrderDoesNotKeep(): void
    {
        $order = $this->order();
        $first = $this->paymentAttempt($order, PaymentStatus::Completed);
        $second = $this->paymentAttempt($order, PaymentStatus::Completed);
        $at = new \DateTimeImmutable('2026-12-04 12:00');
        $order->followPayment($first, false, $at);

        self::assertFalse($order->followPayment($second, true, new \DateTimeImmutable()));
        self::assertTrue($order->keeps($first));
        self::assertFalse($order->keeps($second));
        self::assertSame($at, $order->getPaidAt());
    }

    public function testAnAttemptPaidAfterTheRegistrationWasCancelledDoesNotPayTheOrder(): void
    {
        $order = $this->order();
        $order->getSubmission()->cancel();
        $payment = $this->paymentAttempt($order, PaymentStatus::Completed);

        self::assertFalse($order->followPayment($payment, true, new \DateTimeImmutable()));
        self::assertSame(OrderState::Placed, $order->getState());
        self::assertFalse($order->keeps($payment));
    }

    public function testAChargebackOfAnExtraPaymentLeavesTheOrderPaid(): void
    {
        $order = $this->order();
        $kept = $this->paymentAttempt($order, PaymentStatus::Completed);
        $order->followPayment($kept, false, new \DateTimeImmutable());
        $extra = $this->paymentAttempt($order, PaymentStatus::Completed);
        $extra->transitionTo(PaymentStatus::ChargedBack);

        self::assertFalse($order->followPayment($extra, true, new \DateTimeImmutable()));
        self::assertSame(OrderState::Paid, $order->getState());
    }

    public function testFailedLatestAttemptCancelsAndARetryStillPays(): void
    {
        $order = $this->order();

        self::assertFalse($order->followPayment($this->paymentAttempt($order, PaymentStatus::Failed), false, new \DateTimeImmutable()));
        self::assertSame(OrderState::Placed, $order->getState());
        self::assertTrue($order->followPayment($this->paymentAttempt($order, PaymentStatus::Expired), true, new \DateTimeImmutable()));
        self::assertSame(OrderState::Cancelled, $order->getState());
        self::assertTrue($order->followPayment($this->paymentAttempt($order, PaymentStatus::Completed), true, new \DateTimeImmutable()));
        self::assertSame(OrderState::Paid, $order->getState());
        self::assertFalse($order->followPayment($this->paymentAttempt($order, PaymentStatus::Cancelled), true, new \DateTimeImmutable()));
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

        $payment = $this->paymentAttempt($order, PaymentStatus::Completed);
        $order->followPayment($payment, true, $at);
        $order->followRefunds(750, $at);
        $payment->transitionTo(PaymentStatus::ChargedBack);
        self::assertTrue($order->followPayment($payment, true, $at));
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
        $order->followPayment($this->paymentAttempt($order, PaymentStatus::Completed), true, $at);
        $order->followRefunds(250, $at);

        $this->expectException(\DomainException::class);
        $order->undoReceivedPayment();
    }

    private function paymentAttempt(Order $order, PaymentStatus $status): SubmissionPayment
    {
        $payment = new SubmissionPayment(Submission::of($order->getSubmission()), 750, 'EUR', 'test');
        $payment->transitionTo($status);

        return $payment;
    }

    private function placedOn(string $at): Order
    {
        return new Order(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form()), 'eur', [
            new OrderLine(0, OrderLineKind::Item, 'Ticket', 2, 500, true, 1000, 0, 1000),
        ], new \DateTimeImmutable($at));
    }
}
