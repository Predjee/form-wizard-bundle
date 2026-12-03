<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\AppliedDiscount;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountType;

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

        $series->setType(DiscountType::Percentage)->setValue(15)->setForms(['other']);

        self::assertEquals(new AppliedDiscount('A', DiscountType::Percentage, 15), $code->toApplied());
        self::assertFalse($code->isUsableFor('form', $this->now));
        self::assertTrue($code->isUsableFor('other', $this->now));
    }

    public function testValidityComesFromTheSeries(): void
    {
        $series = $this->series()->setValidUntil(new \DateTimeImmutable('2026-05-31'));
        $code = $series->newCode('A');

        self::assertFalse($code->isUsableFor('form', $this->now));

        $series->setValidUntil(null);
        self::assertTrue($code->isUsableFor('form', $this->now));
    }

    public function testSwitchingTheSeriesOffSwitchesEveryCodeOff(): void
    {
        $series = $this->series();
        $code = $series->newCode('A');

        $series->setActive(false);

        self::assertFalse($code->isActive());
        self::assertFalse($code->isUsableFor('form', $this->now));
    }

    public function testOneCodeCanBeSwitchedOffOnItsOwn(): void
    {
        $series = $this->series();
        $off = $series->newCode('A')->setActive(false);
        $on = $series->newCode('B');

        self::assertFalse($off->isUsableFor('form', $this->now));
        self::assertTrue($on->isUsableFor('form', $this->now));
    }

    private function series(): DiscountCodeSeries
    {
        return new DiscountCodeSeries()->setName('Members')->setType(DiscountType::Fixed)->setValue(500)->setForms(['form']);
    }
}
