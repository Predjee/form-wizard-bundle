<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\AppliedDiscount;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountType;

final class DiscountCodeTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-06-01 12:00:00');
    }

    public function testCodeIsTrimmedAndUppercased(): void
    {
        self::assertSame('SPRING-ÄB', new DiscountCode()->setCode('  spring-äb ')->getCode());
    }

    public function testNonPositiveMaximumMeansUnlimited(): void
    {
        $code = new DiscountCode();

        self::assertNull($code->setMaxUses(0)->getMaxUses());
        self::assertNull($code->setMaxUses(-3)->getMaxUses());
        self::assertSame(5, $code->setMaxUses(5)->getMaxUses());
    }

    public function testNegativeValueBecomesZero(): void
    {
        self::assertSame(0, new DiscountCode()->setValue(-10)->getValue());
    }

    public function testUsableWithoutRestrictions(): void
    {
        self::assertTrue($this->code()->isUsableFor('any-form', $this->now));
    }

    public function testInactiveCodeIsNotUsable(): void
    {
        self::assertFalse($this->code()->setActive(false)->isUsableFor('form', $this->now));
    }

    public function testValidityWindowIsInclusive(): void
    {
        $code = $this->code()->setValidFrom($this->now)->setValidUntil($this->now);

        self::assertTrue($code->isUsableFor('form', $this->now));
        self::assertFalse($code->isUsableFor('form', $this->now->modify('-1 second')));
        self::assertFalse($code->isUsableFor('form', $this->now->modify('+1 second')));
    }

    public function testUsedUpCodeIsNotUsable(): void
    {
        $code = $this->code()->setMaxUses(2);
        $this->setUses($code, 1);
        self::assertTrue($code->isUsableFor('form', $this->now));

        $this->setUses($code, 2);
        self::assertFalse($code->isUsableFor('form', $this->now));
    }

    public function testCodeLimitedToForms(): void
    {
        $code = $this->code()->setForms(['form-a', 'form-b', 'form-a']);

        self::assertSame(['form-a', 'form-b'], $code->getForms());
        self::assertTrue($code->isUsableFor('form-b', $this->now));
        self::assertFalse($code->isUsableFor('form-c', $this->now));
    }

    public function testToApplied(): void
    {
        self::assertEquals(
            new AppliedDiscount('SPRING', DiscountType::Fixed, 500),
            $this->code()->setType(DiscountType::Fixed)->setValue(500)->toApplied(),
        );
    }

    private function code(): DiscountCode
    {
        return new DiscountCode()->setCode('spring')->setValue(10);
    }

    // Uses only grow through the repository's atomic update, so the test sets them directly.
    private function setUses(DiscountCode $code, int $uses): void
    {
        new \ReflectionProperty(DiscountCode::class, 'uses')->setValue($code, $uses);
    }
}
