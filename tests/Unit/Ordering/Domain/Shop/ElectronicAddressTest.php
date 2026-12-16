<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Domain\Shop;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Ordering\Domain\Shop\ElectronicAddress;

final class ElectronicAddressTest extends TestCase
{
    public function testAPeppolIdIsReadAsSchemeAndId(): void
    {
        $address = ElectronicAddress::tryFrom(' 0208 : be0123456789 ');

        self::assertSame(['0208', 'BE0123456789'], [$address?->scheme, $address?->id]);
        self::assertSame('0208:BE0123456789', $address?->toString());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notAPeppolId(): iterable
    {
        yield 'no scheme' => ['12345678'];
        yield 'a scheme of three digits' => ['106:12345678'];
        yield 'no id' => ['0106:'];
        yield 'markup' => ['0106:<b>1</b>'];
        yield 'too long' => ['0106:' . str_repeat('1', 60)];
    }

    #[DataProvider('notAPeppolId')]
    public function testWhatIsNoPeppolIdIsRefused(string $value): void
    {
        self::assertNull(ElectronicAddress::tryFrom($value));
    }

    public function testADutchSellerIsFoundByTheChamberOfCommerceNumber(): void
    {
        self::assertSame('0106:40123456', ElectronicAddress::derivedFor('NL', '4012 3456', 'NL819197009B01')?->toString());
        self::assertNull(ElectronicAddress::derivedFor('NL', null, 'NL819197009B01'));
    }

    public function testABelgianSellerIsFoundByTheEnterpriseNumber(): void
    {
        self::assertSame('0208:0123456789', ElectronicAddress::derivedFor('BE', '0123.456.789', null)?->toString());
        self::assertSame('0208:0123456789', ElectronicAddress::derivedFor('BE', null, 'BE0123456789')?->toString());
    }

    public function testASellerElsewhereHasNoAddressWithoutGivingOne(): void
    {
        self::assertNull(ElectronicAddress::derivedFor('DE', 'HRB 12345', 'DE123456789'));
    }
}
