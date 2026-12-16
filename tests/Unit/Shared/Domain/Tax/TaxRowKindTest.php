<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared\Domain\Tax;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Shared\Domain\Tax\TaxRowKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;

final class TaxRowKindTest extends TestCase
{
    /**
     * @return iterable<string, array{TaxScheme, TaxRowKind, bool, bool}>
     */
    public static function schemes(): iterable
    {
        yield 'origin' => [TaxScheme::Origin, TaxRowKind::Rate, true, false];
        yield 'destination' => [TaxScheme::Destination, TaxRowKind::ForeignRate, true, false];
        yield 'reverse charge' => [TaxScheme::ReverseCharge, TaxRowKind::ReverseCharge, false, false];
        yield 'zero rated' => [TaxScheme::ZeroRated, TaxRowKind::ZeroRated, false, false];
        yield 'exempt' => [TaxScheme::Exempt, TaxRowKind::Exempt, true, true];
    }

    #[DataProvider('schemes')]
    public function testEverySchemeIsOneKindThatAConsumerIsToldAboutOrNot(TaxScheme $scheme, TaxRowKind $kind, bool $shownWithTax, bool $shownWithoutTax): void
    {
        self::assertSame($kind, TaxRowKind::of($scheme));
        self::assertSame($shownWithTax, $kind->showsToConsumer(210));
        self::assertSame($shownWithoutTax, $kind->showsToConsumer(0));
    }
}
