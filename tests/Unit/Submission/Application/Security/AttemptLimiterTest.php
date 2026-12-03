<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Application\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Yiggle\FormWizardBundle\Submission\Application\Security\AttemptLimiter;

final class AttemptLimiterTest extends TestCase
{
    private AttemptLimiter $limiter;

    protected function setUp(): void
    {
        $this->limiter = new AttemptLimiter(new ArrayAdapter(), new LockFactory(new InMemoryStore()));
    }

    public function testAttemptAllowsUpToTheMaximumThenRefuses(): void
    {
        self::assertTrue($this->limiter->attempt('preview', '10.0.0.1', 2, 3600));
        self::assertTrue($this->limiter->attempt('preview', '10.0.0.1', 2, 3600));
        self::assertFalse($this->limiter->attempt('preview', '10.0.0.1', 2, 3600));
        self::assertTrue($this->limiter->isExhausted('preview', '10.0.0.1', 2));
    }

    public function testMaximumOfZeroDisablesTheLimit(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            self::assertTrue($this->limiter->attempt('preview', '10.0.0.1', 0, 3600));
        }
        self::assertFalse($this->limiter->isExhausted('preview', '10.0.0.1', 0));
    }

    public function testIsExhaustedDoesNotCount(): void
    {
        $this->limiter->hit('limit', '10.0.0.1', 3600);

        self::assertFalse($this->limiter->isExhausted('limit', '10.0.0.1', 2));
        self::assertFalse($this->limiter->isExhausted('limit', '10.0.0.1', 2));

        $this->limiter->hit('limit', '10.0.0.1', 3600);
        self::assertTrue($this->limiter->isExhausted('limit', '10.0.0.1', 2));
    }

    public function testExpiredWindowStartsAgain(): void
    {
        // A negative interval puts the end of the window in the past.
        $this->limiter->hit('limit', '10.0.0.1', -1);

        self::assertFalse($this->limiter->isExhausted('limit', '10.0.0.1', 1));
        self::assertTrue($this->limiter->attempt('limit', '10.0.0.1', 1, 3600));
    }

    public function testBucketsAndSubjectsAreCountedSeparately(): void
    {
        $this->limiter->hit('limit', '10.0.0.1', 3600);

        self::assertTrue($this->limiter->isExhausted('limit', '10.0.0.1', 1));
        self::assertFalse($this->limiter->isExhausted('limit', '10.0.0.2', 1));
        self::assertFalse($this->limiter->isExhausted('preview', '10.0.0.1', 1));
    }

    public function testRefundGivesBackOneAttempt(): void
    {
        self::assertTrue($this->limiter->attempt('discount', '10.0.0.1', 1, 3600));
        $this->limiter->refund('discount', '10.0.0.1');

        self::assertFalse($this->limiter->isExhausted('discount', '10.0.0.1', 1));
        self::assertTrue($this->limiter->attempt('discount', '10.0.0.1', 1, 3600));
    }

    public function testRefundWithoutAnAttemptDoesNothing(): void
    {
        $this->limiter->refund('discount', '10.0.0.1');

        self::assertTrue($this->limiter->attempt('discount', '10.0.0.1', 1, 3600));
        self::assertFalse($this->limiter->attempt('discount', '10.0.0.1', 1, 3600));
    }
}
