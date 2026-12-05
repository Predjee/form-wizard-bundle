<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Refund;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\RefundCalculator;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\RefundNotPossible;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\RefundPlan;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLine;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLineKind;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\RefundStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InvoiceFixtures;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\RefundFixtures;

final class RefundCalculatorTest extends TestCase
{
    public function testATicketIsRefundedAtWhatWasPaidForItAfterTheDiscount(): void
    {
        [$order] = RefundFixtures::paidOrder();

        $plan = RefundCalculator::plan($order, [], [
            RefundFixtures::TICKETS => 1,
        ]);

        self::assertSame(900, $plan->amount->cents);
        self::assertSame([[
            'line' => RefundFixtures::TICKETS,
            'quantity' => 1,
            'grossCents' => 900,
            'taxCents' => 156,
        ]], $plan->lines);
        self::assertFalse($plan->completesOrder);
    }

    public function testAPartialThenAFullRefundAddUpToWhatWasPaid(): void
    {
        [$order, $payment] = RefundFixtures::paidOrder();
        $first = $this->refund($order, $payment, 1, RefundCalculator::plan($order, [], [
            RefundFixtures::TICKETS => 1,
        ]));

        $rest = RefundCalculator::plan($order, [$first], null);

        self::assertSame(1900, $rest->amount->cents);
        self::assertTrue($rest->completesOrder);
        self::assertSame([
            RefundFixtures::TICKETS => 1,
            RefundFixtures::BOOK => 1,
        ], array_column($rest->lines, 'quantity', 'line'));
        self::assertSame(2800, $first->getAmountCents() + $rest->amount->cents);
        self::assertSame(347 + 83 - 35, 156 + array_sum(array_column($rest->lines, 'taxCents')));
    }

    public function testEverythingAtOnceIsTheOrderTotal(): void
    {
        [$order] = RefundFixtures::paidOrder();

        $plan = RefundCalculator::plan($order, [], null);

        self::assertSame(2800, $plan->amount->cents);
        self::assertSame(395, array_sum(array_column($plan->lines, 'taxCents')));
        self::assertTrue($plan->completesOrder);
    }

    public function testUnitsOfALineAddUpToTheLineWhateverTheRounding(): void
    {
        $submission = new WizardSubmission('odd')->setForm(new WizardForm('odd-form'))->setData([]);
        $order = new Order($submission, 'EUR', [new OrderLine(0, OrderLineKind::Item, 'Seat', 3, 1000, true, 826, 174, 1000)], new \DateTimeImmutable());
        $line = $order->getLines()[0];
        new \ReflectionProperty($line, 'id')->setValue($line, 7);
        $order->followPayment(PaymentStatus::Completed, true, new \DateTimeImmutable());
        $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test');

        $refunds = [];
        foreach ([1, 2, 3] as $sequence) {
            $refunds[] = $this->refund($order, $payment, $sequence, RefundCalculator::plan($order, $refunds, [
                7 => 1,
            ]));
        }

        self::assertSame([333, 333, 334], array_map(static fn (Refund $refund): int => $refund->getAmountCents(), $refunds));
        self::assertSame(174, array_sum(array_map(static fn (Refund $refund): int => $refund->getLines()[0]['taxCents'], $refunds)));
    }

    public function testMoreThanIsLeftIsRefused(): void
    {
        [$order, $payment] = RefundFixtures::paidOrder();
        $first = $this->refund($order, $payment, 1, RefundCalculator::plan($order, [], [
            RefundFixtures::TICKETS => 2,
        ]));

        $this->expectRefusal(RefundNotPossible::MORE_THAN_LEFT);
        RefundCalculator::plan($order, [$first], [
            RefundFixtures::TICKETS => 1,
        ]);
    }

    public function testAPendingRefundCountsButAFailedOneDoesNot(): void
    {
        [$order, $payment] = RefundFixtures::paidOrder();
        $everything = RefundCalculator::plan($order, [], null);
        $failed = $this->refund($order, $payment, 1, $everything);
        $failed->follow(RefundStatus::Failed, 're_1', new \DateTimeImmutable());
        $pending = $this->refund($order, $payment, 2, $everything);

        self::assertSame(2800, RefundCalculator::plan($order, [$failed], null)->amount->cents);
        self::assertSame(0, RefundCalculator::leftCents($order, [$failed, $pending]));
        $this->expectRefusal(RefundNotPossible::NOTHING_SELECTED);
        RefundCalculator::plan($order, [$failed, $pending], null);
    }

    public function testDiscountLinesAndUnknownLinesCannotBeSelected(): void
    {
        [$order] = RefundFixtures::paidOrder();

        $this->expectRefusal(RefundNotPossible::UNKNOWN_LINE);
        RefundCalculator::plan($order, [], [
            3 => 1,
        ]);
    }

    public function testNegativeQuantitiesAreRefused(): void
    {
        [$order] = RefundFixtures::paidOrder();

        $this->expectRefusal(RefundNotPossible::MORE_THAN_LEFT);
        RefundCalculator::plan($order, [], [
            RefundFixtures::TICKETS => 2,
            RefundFixtures::BOOK => -1,
        ]);
    }

    public function testAnUnpaidOrderCannotBeRefunded(): void
    {
        $submission = new WizardSubmission('unpaid')->setForm(new WizardForm('unpaid-form'))->setData([]);

        $this->expectRefusal(RefundNotPossible::NOT_PAID);
        RefundCalculator::plan(InvoiceFixtures::order($submission), [], null);
    }

    private function refund(Order $order, SubmissionPayment $payment, int $sequence, RefundPlan $plan): Refund
    {
        return new Refund($order, $payment, $sequence, 'key-' . $sequence, $plan->amount->cents, $plan->lines, new \DateTimeImmutable());
    }

    private function expectRefusal(string $reason): void
    {
        $this->expectException(RefundNotPossible::class);
        $this->expectExceptionMessage('yiggle_form_wizard.commerce.refund.errors.' . $reason);
    }
}
