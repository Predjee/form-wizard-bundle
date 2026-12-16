<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Payment\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

final class PaymentSettingsCustomersTest extends TestCase
{
    public function testANewFormFollowsTheShop(): void
    {
        $settings = new PaymentSettings(PaymentMode::Online);

        self::assertFalse($settings->hasOwnCustomers());
        self::assertNull($settings->getBuyers());
        self::assertNull($settings->getSalesRegion());
    }

    public function testAFormCanHaveItsOwnCustomersAndFollowTheShopAgain(): void
    {
        $own = new PaymentSettings(PaymentMode::Online)->withOwnCustomers(Buyers::Businesses, SalesRegion::Abroad);

        self::assertTrue($own->hasOwnCustomers());
        self::assertSame(Buyers::Businesses, $own->getBuyers());
        self::assertSame(SalesRegion::Abroad, $own->getSalesRegion());
        self::assertFalse($own->withShopCustomers()->hasOwnCustomers());
    }
}
