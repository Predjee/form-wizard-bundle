<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\Application\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Commerce\Application\Admin\DiscountTerms;
use Yiggle\Hive\Commerce\Application\Admin\InvalidDiscountCode;
use Yiggle\Hive\Commerce\Domain\Model\DiscountType;

final class DiscountTermsTest extends TestCase
{
    public function testAPercentageIsWholeAndAFixedAmountIsInCents(): void
    {
        self::assertSame(15, DiscountTerms::fromAdmin([
            'type' => 'percentage',
            'value' => '14.6',
        ])->value);
        $fixed = DiscountTerms::fromAdmin([
            'type' => 'fixed',
            'value' => '12.50',
        ]);
        self::assertSame(DiscountType::Fixed, $fixed->type);
        self::assertSame(1250, $fixed->value);
    }

    public function testFormsActiveStateAndDatesAreRead(): void
    {
        $terms = DiscountTerms::fromAdmin([
            'value' => 10,
            'forms' => ['a', '', 7, 'b'],
            'active' => false,
            'validFrom' => '2027-01-01T00:00:00',
            'validUntil' => ' ',
        ]);

        self::assertSame(['a', 'b'], $terms->forms);
        self::assertFalse($terms->active);
        self::assertEquals(new \DateTimeImmutable('2027-01-01'), $terms->validFrom);
        self::assertNull($terms->validUntil);
        self::assertTrue(DiscountTerms::fromAdmin([
            'value' => 10,
        ])->active, 'A new code is active unless the editor says otherwise.');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'no value' => [[], 'invalid_value'];
        yield 'zero' => [[
            'value' => '0',
        ], 'invalid_value'];
        yield 'more than 100 percent' => [[
            'value' => '101',
        ], 'invalid_value'];
        yield 'a fixed amount below a cent' => [[
            'type' => 'fixed',
            'value' => '0.004',
        ], 'invalid_value'];
        yield 'a date that is none' => [[
            'value' => 10,
            'validFrom' => 'next blursday',
        ], 'invalid_date'];
        yield 'an end before the start' => [[
            'value' => 10,
            'validFrom' => '2027-02-01',
            'validUntil' => '2027-01-31',
        ], 'until_before_from'];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('refused')]
    public function testRefusesWhatCannotWork(array $data, string $reason): void
    {
        $this->expectException(InvalidDiscountCode::class);
        $this->expectExceptionMessage('yiggle_hive.commerce.discount_codes.' . $reason);

        DiscountTerms::fromAdmin($data);
    }
}
