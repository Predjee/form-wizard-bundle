<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared\Application\RateLimit;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Shared\Application\RateLimit\RateLimitPolicy;
use Yiggle\Hive\Tests\Support\Shared\InMemoryRateLimiter;

final class RateLimitPolicyTest extends TestCase
{
    public function testAMaximumOfZeroDisablesTheLimit(): void
    {
        $limiter = InMemoryRateLimiter::allowing(0)->create('client');

        for ($i = 0; $i < 100; ++$i) {
            self::assertTrue($limiter->consume()->isAccepted());
        }
    }

    public function testARefusedClientMayRetryWithinTheInterval(): void
    {
        $limiter = InMemoryRateLimiter::allowing(2, 600)->create('client');
        $start = time();

        self::assertTrue($limiter->consume()->isAccepted());
        self::assertTrue($limiter->consume()->isAccepted());
        $refused = $limiter->consume();

        self::assertFalse($refused->isAccepted());
        self::assertGreaterThan($start, $refused->getRetryAfter()->getTimestamp());
        self::assertLessThanOrEqual($start + 601, $refused->getRetryAfter()->getTimestamp());
    }

    public function testEveryClientHasItsOwnLimit(): void
    {
        $limiter = InMemoryRateLimiter::allowing(1);

        self::assertTrue($limiter->create('a')->consume()->isAccepted());
        self::assertFalse($limiter->create('a')->consume()->isAccepted());
        self::assertTrue($limiter->create('b')->consume()->isAccepted());
    }

    public function testTheKeyDoesNotRevealTheSubject(): void
    {
        self::assertStringNotContainsString('ada@example.com', RateLimitPolicy::key('ada@example.com'));
        self::assertSame(RateLimitPolicy::key('ada@example.com'), RateLimitPolicy::key('ada@example.com'));
    }
}
