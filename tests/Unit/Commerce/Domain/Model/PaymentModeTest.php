<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Commerce\Domain\Model\PaymentMode;

final class PaymentModeTest extends TestCase
{
    public function testItHasExpectedBackedValues(): void
    {
        self::assertSame('offline', PaymentMode::Offline->value);
        self::assertSame('online', PaymentMode::Online->value);
        self::assertCount(2, PaymentMode::cases());
    }

    public function testTryFrom(): void
    {
        self::assertSame(PaymentMode::Offline, PaymentMode::tryFrom('offline'));
        self::assertNull(PaymentMode::tryFrom('none'), 'The 0.6 migration moves the old modes (ADR 025).');
        self::assertNull(PaymentMode::tryFrom('unknown'));
    }
}
