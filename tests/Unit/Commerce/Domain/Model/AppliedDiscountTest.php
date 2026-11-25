<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Domain\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\AppliedDiscount;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountType;

final class AppliedDiscountTest extends TestCase
{
    #[DataProvider('amounts')]
    public function testAmountFor(DiscountType $type, int $value, int $total, int $expected): void
    {
        self::assertSame($expected, new AppliedDiscount('CODE', $type, $value)->amountFor($total));
    }

    /**
     * @return iterable<string, array{DiscountType, int, int, int}>
     */
    public static function amounts(): iterable
    {
        yield 'percentage' => [DiscountType::Percentage, 25, 2000, 500];
        yield 'percentage rounds half up' => [DiscountType::Percentage, 15, 1010, 152];
        yield 'percentage rounds down below half' => [DiscountType::Percentage, 15, 1003, 150];
        yield 'percentage above 100 is clamped' => [DiscountType::Percentage, 150, 2000, 2000];
        yield 'negative percentage gives nothing' => [DiscountType::Percentage, -10, 2000, 0];
        yield 'fixed amount' => [DiscountType::Fixed, 500, 2000, 500];
        yield 'fixed amount never exceeds the total' => [DiscountType::Fixed, 5000, 2000, 2000];
        yield 'negative fixed amount gives nothing' => [DiscountType::Fixed, -500, 2000, 0];
        yield 'zero total' => [DiscountType::Fixed, 500, 0, 0];
        yield 'negative total' => [DiscountType::Percentage, 50, -100, 0];
    }

    public function testArrayRoundTrip(): void
    {
        $discount = new AppliedDiscount('SPRING', DiscountType::Fixed, 750);

        self::assertSame([
            'code' => 'SPRING',
            'type' => 'fixed',
            'value' => 750,
        ], $discount->toArray());
        self::assertEquals($discount, AppliedDiscount::fromArray($discount->toArray()));
    }

    #[DataProvider('invalidSnapshots')]
    public function testFromArrayRejectsInvalidData(mixed $data): void
    {
        self::assertNull(AppliedDiscount::fromArray($data));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidSnapshots(): iterable
    {
        yield 'not an array' => ['SPRING'];
        yield 'null' => [null];
        yield 'missing code' => [[
            'type' => 'fixed',
            'value' => 1,
        ]];
        yield 'value as string' => [[
            'code' => 'X',
            'type' => 'fixed',
            'value' => '1',
        ]];
        yield 'unknown type' => [[
            'code' => 'X',
            'type' => 'free',
            'value' => 1,
        ]];
        yield 'missing type' => [[
            'code' => 'X',
            'value' => 1,
        ]];
    }
}
