<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Discount\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Discount\Domain\Model\AppliedDiscount;
use Yiggle\Hive\Discount\Domain\Model\DiscountCodeSeries;
use Yiggle\Hive\Discount\Domain\Model\DiscountType;

final class DiscountCodeSeriesTest extends TestCase
{
    private \DateTimeImmutable $now;

    #[\Override]
    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-06-01 12:00:00');
    }

    public function testCodeOfASeriesIsSingleUseWithTheSeriesDiscount(): void
    {
        $code = $this->series()->newCode('spring-abc');

        self::assertSame('SPRING-ABC', $code->getCode());
        self::assertTrue($code->isSingleUse());
        self::assertEquals(new AppliedDiscount('SPRING-ABC', DiscountType::Fixed, 500), $code->toApplied());
    }

    public function testChangingTheSeriesChangesItsCodes(): void
    {
        $series = $this->series();
        $code = $series->newCode('A');

        $series->changeType(DiscountType::Percentage)->changeValue(15)->restrictToForms(['other']);

        self::assertEquals(new AppliedDiscount('A', DiscountType::Percentage, 15), $code->toApplied());
        self::assertFalse($code->isUsableFor('form', $this->now));
        self::assertTrue($code->isUsableFor('other', $this->now));
    }

    public function testValidityComesFromTheSeries(): void
    {
        $series = $this->series()->changeValidity(null, new \DateTimeImmutable('2026-05-31'));
        $code = $series->newCode('A');

        self::assertFalse($code->isUsableFor('form', $this->now));

        $series->changeValidity(null, null);
        self::assertTrue($code->isUsableFor('form', $this->now));
    }

    public function testSwitchingTheSeriesOffSwitchesEveryCodeOff(): void
    {
        $series = $this->series();
        $code = $series->newCode('A');

        $series->deactivate();

        self::assertFalse($code->isActive());
        self::assertFalse($code->isUsableFor('form', $this->now));
    }

    public function testOneCodeCanBeSwitchedOffOnItsOwn(): void
    {
        $series = $this->series();
        $off = $series->newCode('A')->deactivate();
        $on = $series->newCode('B');

        self::assertFalse($off->isUsableFor('form', $this->now));
        self::assertTrue($on->isUsableFor('form', $this->now));
    }

    public function testACodeOfASeriesTakesItsTermsFromTheSeries(): void
    {
        $code = $this->series()->newCode('A');

        $this->expectException(\DomainException::class);
        $code->changeValue(50);
    }

    private function series(): DiscountCodeSeries
    {
        return new DiscountCodeSeries()->rename('Members')->changeType(DiscountType::Fixed)->changeValue(500)->restrictToForms(['form']);
    }
}
