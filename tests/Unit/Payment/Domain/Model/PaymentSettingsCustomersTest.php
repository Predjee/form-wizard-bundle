<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Payment\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

final class PaymentSettingsCustomersTest extends TestCase
{
    public function testASimpleRegistrationHasNoOwnCustomers(): void
    {
        self::assertFalse(new PaymentSettings(PaymentMode::Online)->hasOwnCustomers());
    }

    public function testSellingSomethingElseToBusinessesOrAbroadHasOwnCustomers(): void
    {
        $settings = new PaymentSettings(PaymentMode::Online);

        self::assertTrue($settings->withSupplyKind(SupplyKind::GoodsSent)->hasOwnCustomers());
        self::assertTrue($settings->withBuyers(Buyers::Businesses)->hasOwnCustomers());
        self::assertTrue($settings->withSalesRegion(SalesRegion::Abroad)->hasOwnCustomers());
    }
}
