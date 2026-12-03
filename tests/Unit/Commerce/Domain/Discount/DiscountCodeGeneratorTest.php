<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Domain\Discount;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Discount\DiscountCodeGenerator;

final class DiscountCodeGeneratorTest extends TestCase
{
    public function testCodesUseOnlyCharactersThatCannotBeMistaken(): void
    {
        $generator = new DiscountCodeGenerator();
        for ($i = 0; $i < 200; ++$i) {
            self::assertMatchesRegularExpression('/^[ABCDEFGHJKMNPQRSTUVWXYZ2-9]{10}$/', $generator->generate());
        }
        self::assertSame(0, preg_match('/[01OIL]/', DiscountCodeGenerator::ALPHABET));
    }

    public function testPrefixIsNormalizedAndKeptInFront(): void
    {
        $code = new DiscountCodeGenerator()->generate(' spring- ', 12);

        self::assertStringStartsWith('SPRING-', $code);
        self::assertSame(7 + 12, \strlen($code));
    }

    public function testShortestCodeStillHasFortyBitsAfterThePrefix(): void
    {
        self::assertGreaterThanOrEqual(40.0, DiscountCodeGenerator::MIN_LENGTH * log(\strlen(DiscountCodeGenerator::ALPHABET), 2));
        self::assertSame(DiscountCodeGenerator::MIN_LENGTH, \strlen(new DiscountCodeGenerator()->generate('', DiscountCodeGenerator::MIN_LENGTH)));
    }

    public function testThousandCodesAreDistinct(): void
    {
        $generator = new DiscountCodeGenerator();
        $codes = [];
        for ($i = 0; $i < 1000; ++$i) {
            $codes[] = $generator->generate('X-');
        }

        self::assertCount(1000, array_unique($codes));
    }

    #[DataProvider('refusedLengths')]
    public function testLengthOutsideTheLimitsIsRefused(int $length): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new DiscountCodeGenerator()->generate('', $length);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedLengths(): iterable
    {
        yield 'too short to be safe' => [DiscountCodeGenerator::MIN_LENGTH - 1];
        yield 'too long' => [DiscountCodeGenerator::MAX_LENGTH + 1];
    }

    #[DataProvider('refusedPrefixes')]
    public function testPrefixWithOtherCharactersIsRefused(string $prefix): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DiscountCodeGenerator::normalizePrefix($prefix);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedPrefixes(): iterable
    {
        yield 'space inside' => ['SPRING SALE'];
        yield 'punctuation' => ['SPRING!'];
        yield 'too long' => [str_repeat('A', DiscountCodeGenerator::MAX_PREFIX_LENGTH + 1)];
    }
}
