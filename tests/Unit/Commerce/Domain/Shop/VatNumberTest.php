<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Domain\Shop;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\VatNumber;

final class VatNumberTest extends TestCase
{
    #[DataProvider('validNumbers')]
    public function testANumberInTheFormatOfItsCountryIsAccepted(string $input, string $country, string $stored): void
    {
        self::assertSame($stored, VatNumber::tryFrom($input, $country)?->value);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function validNumbers(): iterable
    {
        yield 'Dutch, with spaces and dots' => ['nl 1234.56789.B01', 'NL', 'NL123456789B01'];
        yield 'Belgian' => ['BE0123456789', 'BE', 'BE0123456789'];
        yield 'German' => ['DE123456789', 'DE', 'DE123456789'];
        yield 'Greek uses EL' => ['EL123456789', 'GR', 'EL123456789'];
        yield 'Austrian' => ['ATU12345678', 'AT', 'ATU12345678'];
        yield 'Swedish' => ['SE123456789001', 'SE', 'SE123456789001'];
    }

    #[DataProvider('invalidNumbers')]
    public function testOtherNumbersAreRefused(string $input, string $country): void
    {
        self::assertNull(VatNumber::tryFrom($input, $country));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidNumbers(): iterable
    {
        yield 'without country code' => ['123456789B01', 'NL'];
        yield 'of another country' => ['DE123456789', 'NL'];
        yield 'one digit short' => ['NL12345678B01', 'NL'];
        yield 'Greek with GR' => ['GR123456789', 'GR'];
        yield 'outside the EU' => ['GB123456789', 'GB'];
        yield 'pattern injection' => ['NL.*', 'NL'];
    }

    public function testEveryMemberStateIsKnown(): void
    {
        self::assertCount(27, VatNumber::countries());
        self::assertContains('GR', VatNumber::countries());
        self::assertNotContains('EL', VatNumber::countries());
    }

    public function testACustomersNumberIsReadByItsOwnPrefix(): void
    {
        $number = VatNumber::fromPrefixed(' el 123.456.789');

        self::assertSame(['EL123456789', 'GR', '123456789'], [$number?->value, $number?->country(), $number?->nationalNumber()]);
        self::assertSame('BE', VatNumber::fromPrefixed('be0123456789')?->country());
        self::assertNull(VatNumber::fromPrefixed('0123456789'));
        self::assertNull(VatNumber::fromPrefixed('GR123456789'));
        self::assertNull(VatNumber::fromPrefixed('BE123'));
    }
}
