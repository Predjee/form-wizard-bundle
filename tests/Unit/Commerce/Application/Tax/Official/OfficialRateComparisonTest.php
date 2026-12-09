<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\Application\Tax\Official;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialRateComparison;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialRateType;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialTaxRate;
use Yiggle\Hive\Commerce\Application\Tax\TaxRates;
use Yiggle\Hive\Commerce\Domain\Model\TaxRateEntry;
use Yiggle\Hive\Commerce\Domain\Model\TaxRateFinding;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Tests\Support\Commerce\InMemoryTaxRateEntries;

final class OfficialRateComparisonTest extends TestCase
{
    private const string TODAY = '2027-03-15';

    private const array BUNDLED = [
        'BE' => [
            'standard' => [[
                'since' => '1996-01-01',
                'rate' => 2100,
            ]],
            'reduced' => [[
                'since' => '1992-04-01',
                'rate' => 1200,
            ]],
            'reduced_2' => [[
                'since' => '1992-04-01',
                'rate' => 600,
            ]],
        ],
    ];

    public function testMatchingRatesFindNothing(): void
    {
        self::assertSame([], $this->compare([
            self::standard(2100, '1996-01-01'),
            self::reduced(1200, '1992-04-01', 'RESTAURANT'),
            self::reduced(600, '1992-04-01', 'FOODSTUFFS'),
            self::reduced(1900, '2016-01-01', 'REGION'),
        ]));
    }

    public function testAnAnnouncedStandardRateIsFoundOnTheDayItStarts(): void
    {
        $findings = $this->compare([
            self::standard(2100, '1996-01-01'),
            self::standard(2200, '2028-01-01'),
            self::reduced(1200, '1992-04-01'),
            self::reduced(600, '1992-04-01', 'BOOKS'),
        ]);

        self::assertSame([['BE', 'standard', 'standard_differs', '2028-01-01', [2200], 2100, true]], self::rows($findings));
    }

    public function testAnAnnouncedRateTheAdministratorAlreadyAddedIsNoFinding(): void
    {
        $findings = $this->compare([
            self::standard(2100, '1996-01-01'),
            self::standard(2200, '2028-01-01'),
        ], [new TaxRateEntry('BE', TaxCategory::Standard, 2200, new \DateTimeImmutable('2028-01-01'))]);

        self::assertSame([], $findings);
    }

    public function testTwoStandardRatesOnOneDayAreAmbiguousNotAGuess(): void
    {
        $findings = $this->compare([
            self::standard(2100, '1996-01-01'),
            self::standard(1900, '1996-01-01', 'IMPORT'),
        ]);

        self::assertSame([['BE', 'standard', 'standard_ambiguous', self::TODAY, [1900, 2100], 2100, false]], self::rows($findings));
    }

    public function testAReducedRateThatIsNoneOfTheOfficialOnesNamesThem(): void
    {
        $findings = $this->compare([
            self::standard(2100, '1996-01-01'),
            self::reduced(1200, '1992-04-01', 'RESTAURANT'),
            self::reduced(700, '2027-01-01', 'FOODSTUFFS'),
        ]);

        self::assertSame([['BE', 'reduced_2', 'reduced_not_official', self::TODAY, [700, 1200], 600, false]], self::rows($findings));
    }

    public function testAStandardRateTheShopLacksIsFound(): void
    {
        $findings = $this->compare([
            new OfficialTaxRate('NL', OfficialRateType::Standard, 2100, new \DateTimeImmutable('2012-10-01')),
        ]);

        self::assertSame([['NL', 'standard', 'standard_differs', self::TODAY, [2100], null, true]], self::rows($findings));
    }

    /**
     * @param list<OfficialTaxRate> $official
     * @param list<TaxRateEntry> $entries
     *
     * @return list<TaxRateFinding>
     */
    private function compare(array $official, array $entries = []): array
    {
        return new OfficialRateComparison(new TaxRates(new InMemoryTaxRateEntries($entries), self::BUNDLED))
            ->findings($official, new \DateTimeImmutable(self::TODAY . ' 09:00'));
    }

    private static function standard(int $rate, string $since, ?string $category = null): OfficialTaxRate
    {
        return new OfficialTaxRate('BE', OfficialRateType::Standard, $rate, new \DateTimeImmutable($since), $category);
    }

    private static function reduced(int $rate, string $since, ?string $category = null): OfficialTaxRate
    {
        return new OfficialTaxRate('BE', OfficialRateType::Reduced, $rate, new \DateTimeImmutable($since), $category);
    }

    /**
     * @param list<TaxRateFinding> $findings
     *
     * @return list<array{string, string, string, string, list<int>, int|null, bool}>
     */
    private static function rows(array $findings): array
    {
        return array_map(static fn (TaxRateFinding $finding): array => [
            $finding->getCountry(),
            $finding->getCategory()->value,
            $finding->getKind()->value,
            $finding->getAppliesOn()->format('Y-m-d'),
            $finding->getOfficialRates(),
            $finding->getShopRateBasisPoints(),
            $finding->canBeAdded(),
        ], $findings);
    }
}
