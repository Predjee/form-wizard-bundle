<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Domain\Shop;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\Iban;

final class IbanTest extends TestCase
{
    #[DataProvider('validNumbers')]
    public function testAValidNumberIsStoredWithoutSpaces(string $input, string $stored): void
    {
        self::assertSame($stored, Iban::tryFrom($input)?->value);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validNumbers(): iterable
    {
        yield 'Dutch, printed' => ['NL91 ABNA 0417 1643 00', 'NL91ABNA0417164300'];
        yield 'Belgian, lower case' => ['be68539007547034', 'BE68539007547034'];
        yield 'German' => ['DE89370400440532013000', 'DE89370400440532013000'];
        yield 'Maltese, the longest in the EU' => ['MT84MALT011000012345MTLCAST001S', 'MT84MALT011000012345MTLCAST001S'];
    }

    #[DataProvider('invalidNumbers')]
    public function testAnInvalidNumberIsRefused(string $input): void
    {
        self::assertNull(Iban::tryFrom($input));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNumbers(): iterable
    {
        yield 'wrong check digits' => ['NL92ABNA0417164300'];
        yield 'one digit changed' => ['NL91ABNA0417164301'];
        yield 'too short' => ['NL91ABNA04'];
        yield 'not a number' => ['bank account'];
        yield 'empty' => [''];
    }

    public function testItIsPrintedInGroupsOfFour(): void
    {
        self::assertSame('NL91 ABNA 0417 1643 00', Iban::tryFrom('NL91ABNA0417164300')?->formatted());
    }
}
