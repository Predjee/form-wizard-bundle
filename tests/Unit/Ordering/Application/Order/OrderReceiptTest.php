<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Application\Order;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Receipt\BuyerKind;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Ordering\Application\Order\OrderLineFactory;
use Yiggle\Hive\Ordering\Application\Order\OrderReceipt;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;

final class OrderReceiptTest extends TestCase
{
    public function testTheReceiptOfAnOrderIsForTheBuyerItWasPlacedBy(): void
    {
        self::assertSame(BuyerKind::Consumer, OrderReceipt::of(self::order(new CustomerTaxProfile()))->getBuyer());
        self::assertSame(BuyerKind::Business, OrderReceipt::of(self::order(new CustomerTaxProfile(business: true, companyName: 'Acme BV')))->getBuyer());
    }

    private static function order(CustomerTaxProfile $customer): Order
    {
        $lines = OrderLineFactory::fromReceipt(new Receipt([new ReceiptLine('Ticket', 1000)], 1000));
        self::assertNotSame([], $lines);

        return new Order(new Submission(new Form()), 'EUR', $lines, new \DateTimeImmutable(), customer: $customer);
    }
}
