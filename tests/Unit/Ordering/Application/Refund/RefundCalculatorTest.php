<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Application\Refund;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Ordering\Application\Refund\RefundCalculator;
use Yiggle\Hive\Ordering\Application\Refund\RefundNotPossible;
use Yiggle\Hive\Ordering\Application\Refund\RefundPlan;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderLine;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineKind;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Support\Ordering\InvoiceFixtures;
use Yiggle\Hive\Tests\Support\Ordering\RefundFixtures;

final class RefundCalculatorTest extends TestCase
{
    public function testATicketIsRefundedAtWhatWasPaidForItAfterTheDiscount(): void
    {
        [$order] = RefundFixtures::paidOrder();

        $plan = RefundCalculator::plan($order, [], [
            RefundFixtures::TICKETS => 1,
        ]);

        self::assertSame(900, $plan->amount->minor);
        self::assertSame([[
            'line' => RefundFixtures::TICKETS,
            'quantity' => 1,
            'grossMinor' => 900,
            'taxMinor' => 156,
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

        self::assertSame(1900, $rest->amount->minor);
        self::assertTrue($rest->completesOrder);
        self::assertSame([
            RefundFixtures::TICKETS => 1,
            RefundFixtures::BOOK => 1,
        ], array_column($rest->lines, 'quantity', 'line'));
        self::assertSame(2800, $first->getAmountMinor() + $rest->amount->minor);
        self::assertSame(347 + 83 - 35, 156 + array_sum(array_column($rest->lines, 'taxMinor')));
    }

    public function testEverythingAtOnceIsTheOrderTotal(): void
    {
        [$order] = RefundFixtures::paidOrder();

        $plan = RefundCalculator::plan($order, [], null);

        self::assertSame(2800, $plan->amount->minor);
        self::assertSame(395, array_sum(array_column($plan->lines, 'taxMinor')));
        self::assertTrue($plan->completesOrder);
    }

    public function testUnitsOfALineAddUpToTheLineWhateverTheRounding(): void
    {
        $submission = new Submission(new Form('odd-form'), 'odd');
        $submission->recordAnswers([], SearchText::none(), AnswerKeys::none());
        $order = new Order($submission, 'EUR', [new OrderLine(0, OrderLineKind::Item, 'Seat', 3, 1000, true, 826, 174, 1000)], new \DateTimeImmutable());
        $line = $order->getLines()[0];
        new \ReflectionProperty($line, 'id')->setValue($line, 7);
        $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test');
        $payment->transitionTo(PaymentStatus::Completed);
        $order->followPayment($payment, true, new \DateTimeImmutable());

        $refunds = [];
        foreach ([1, 2, 3] as $sequence) {
            $refunds[] = $this->refund($order, $payment, $sequence, RefundCalculator::plan($order, $refunds, [
                7 => 1,
            ]));
        }

        self::assertSame([333, 333, 334], array_map(static fn (Refund $refund): int => $refund->getAmountMinor(), $refunds));
        self::assertSame(174, array_sum(array_map(static fn (Refund $refund): int => $refund->getLines()[0]['taxMinor'], $refunds)));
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

        self::assertSame(2800, RefundCalculator::plan($order, [$failed], null)->amount->minor);
        self::assertSame(0, RefundCalculator::leftMinor($order, [$failed, $pending]));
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
        $submission = new Submission(new Form('unpaid-form'), 'unpaid');
        $submission->recordAnswers([], SearchText::none(), AnswerKeys::none());

        $this->expectRefusal(RefundNotPossible::NOT_PAID);
        RefundCalculator::plan(InvoiceFixtures::order($submission), [], null);
    }

    private function refund(Order $order, SubmissionPayment $payment, int $sequence, RefundPlan $plan): Refund
    {
        return new Refund($order, $payment, $sequence, 'key-' . $sequence, $plan->amount->minor, $plan->lines, new \DateTimeImmutable());
    }

    private function expectRefusal(string $reason): void
    {
        $this->expectException(RefundNotPossible::class);
        $this->expectExceptionMessage('yiggle_hive.commerce.refund.errors.' . $reason);
    }

    public function testAnAmountIsSpreadOverTheItemsWithoutSendingUnitsBack(): void
    {
        [$order] = RefundFixtures::paidOrder();

        $plan = RefundCalculator::planAmount($order, [], 1400);

        self::assertSame(1400, $plan->amount->minor);
        self::assertSame(1400, array_sum(array_column($plan->lines, 'grossMinor')));
        self::assertSame([0], array_values(array_unique(array_column($plan->lines, 'quantity'))));
        self::assertEqualsWithDelta(395 / 2, array_sum(array_column($plan->lines, 'taxMinor')), 1);
        self::assertFalse($plan->completesOrder);
    }

    public function testAnAmountThenTheRestAddUpToWhatWasPaid(): void
    {
        [$order, $payment] = RefundFixtures::paidOrder();
        $first = $this->refund($order, $payment, 1, RefundCalculator::planAmount($order, [], 500));

        $rest = RefundCalculator::plan($order, [$first], null);

        self::assertSame(2300, $rest->amount->minor);
        self::assertTrue($rest->completesOrder);
        self::assertSame(395, array_sum(array_column($first->getLines(), 'taxMinor')) + array_sum(array_column($rest->lines, 'taxMinor')));
        foreach ($rest->lines as $line) {
            self::assertGreaterThan(0, $line['grossMinor']);
        }
    }

    public function testAnAmountThatCoversWhatIsLeftRefundsEverything(): void
    {
        [$order] = RefundFixtures::paidOrder();

        $plan = RefundCalculator::planAmount($order, [], 2800);

        self::assertSame(2800, $plan->amount->minor);
        self::assertTrue($plan->completesOrder);
    }
}
