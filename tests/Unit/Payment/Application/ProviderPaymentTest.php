<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Payment\Application;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Payment\Application\ProviderPayment;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;

final class ProviderPaymentTest extends TestCase
{
    public function testAChargebackOnAPaidPaymentIsFollowedAsChargedBack(): void
    {
        self::assertSame(PaymentStatus::ChargedBack, new ProviderPayment(PaymentStatus::Completed, chargedBackMinor: 100)->effectiveStatus());
        self::assertSame(PaymentStatus::ChargedBack, new ProviderPayment(PaymentStatus::Refunded, 1000, 100)->effectiveStatus());
    }

    public function testWithoutAChargebackTheStatusIsTheProviders(): void
    {
        self::assertSame(PaymentStatus::Completed, new ProviderPayment(PaymentStatus::Completed, refundedMinor: 300)->effectiveStatus());
        self::assertSame(PaymentStatus::Open, new ProviderPayment(PaymentStatus::Open, chargedBackMinor: 100)->effectiveStatus());
    }

    public function testAmountsCannotBeNegative(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ProviderPayment(PaymentStatus::Completed, refundedMinor: -1);
    }

    public function testAChargebackIsReportedAsAnAmount(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ProviderPayment(PaymentStatus::ChargedBack);
    }
}
