<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLine;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLineKind;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderState;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;

final class OrderTest extends TestCase
{
    public function testTotalIsTheSumOfTheLines(): void
    {
        $order = $this->order();

        self::assertSame(750, $order->getTotal()->cents);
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
        return new Order(new WizardSubmission(), 'eur', [
            new OrderLine(0, OrderLineKind::Item, 'Ticket', 2, 500, true, 1000, 0, 1000),
            new OrderLine(1, OrderLineKind::Discount, 'Discount', 1, -250, true, -250, 0, -250, sourceOption: 'CODE'),
        ], new \DateTimeImmutable());
    }
}
