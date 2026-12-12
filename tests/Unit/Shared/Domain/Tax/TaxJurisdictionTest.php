<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared\Domain\Tax;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;

final class TaxJurisdictionTest extends TestCase
{
    public function testTheCodeReadsBackIntoTheSameJurisdiction(): void
    {
        foreach ([TaxJurisdiction::country('NL'), TaxJurisdiction::subdivision('US', 'CA'), TaxJurisdiction::subdivision('US', 'NY', 'NEW_YORK_CITY')] as $jurisdiction) {
            self::assertTrue($jurisdiction->equals(TaxJurisdiction::fromCode($jurisdiction->code())), $jurisdiction->code());
        }
        self::assertSame(['US', 'CA', 'LOS_ANGELES'], [
            TaxJurisdiction::fromCode('US-CA:LOS_ANGELES')->country,
            TaxJurisdiction::fromCode('US-CA:LOS_ANGELES')->subdivision,
            TaxJurisdiction::fromCode('US-CA:LOS_ANGELES')->locality,
        ]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCodes(): iterable
    {
        yield 'a country name' => ['Nederland'];
        yield 'lower case' => ['nl'];
        yield 'an empty subdivision' => ['US-'];
        yield 'a locality without subdivision' => ['US:LA'];
        yield 'a locality with spaces' => ['US-CA:LOS ANGELES'];
    }

    #[DataProvider('invalidCodes')]
    public function testRefusesWhatIsNoJurisdictionCode(string $code): void
    {
        $this->expectException(\InvalidArgumentException::class);

        TaxJurisdiction::fromCode($code);
    }
}
