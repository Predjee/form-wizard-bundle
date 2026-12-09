<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\Application\Tax;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\Hive\Commerce\Application\Admin\Shop\SellerTaxRateSchedule;
use Yiggle\Hive\Commerce\Application\Tax\DefaultSellerTaxProfile;
use Yiggle\Hive\Commerce\Application\Tax\SellerTaxRatePercentages;
use Yiggle\Hive\Commerce\Application\Tax\TaxRates;
use Yiggle\Hive\Commerce\Domain\Model\TaxRateEntry;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Tests\Support\Commerce\InMemoryTaxRateEntries;

/**
 * A rate type the administrator adds is offered on price fields from its start date (ADR 026).
 */
final class SellerTaxRatePercentagesTest extends TestCase
{
    private const string TODAY = '2027-03-15';

    private const array BUNDLED = [
        'NL' => [
            'standard' => [[
                'since' => '2012-10-01',
                'rate' => 2100,
            ]],
            'reduced' => [[
                'since' => '2019-01-01',
                'rate' => 900,
            ]],
        ],
    ];

    public function testTheBundledRatesOfTheSellerAndZeroAreOffered(): void
    {
        self::assertSame([
            'standard' => '21',
            'reduced' => '9',
            'zero' => '0',
        ], $this->percentages([])->current());
    }

    public function testARateTypeAddedFromTodayIsOffered(): void
    {
        $entry = new TaxRateEntry('NL', TaxCategory::SecondReduced, 500, new \DateTimeImmutable(self::TODAY));

        self::assertSame([
            'standard' => '21',
            'reduced' => '9',
            'reduced_2' => '5',
            'zero' => '0',
        ], $this->percentages([$entry])->current());
    }

    public function testARateTypeStartingLaterIsNotOfferedYet(): void
    {
        $entry = new TaxRateEntry('NL', TaxCategory::SecondReduced, 500, new \DateTimeImmutable('2027-04-01'));

        self::assertArrayNotHasKey('reduced_2', $this->percentages([$entry])->current());
    }

    public function testEveryRateTypeCanBeAddedWithTheRateInForceAsSuggestion(): void
    {
        $entry = new TaxRateEntry('NL', TaxCategory::Reduced, 950, new \DateTimeImmutable(self::TODAY));
        $schedule = new SellerTaxRateSchedule($this->rates([$entry]), new MockClock(self::TODAY . ' 10:00'));

        self::assertSame([
            [
                'category' => 'standard',
                'suggestion' => '21',
            ],
            [
                'category' => 'reduced',
                'suggestion' => '9.5',
            ],
            [
                'category' => 'reduced_2',
                'suggestion' => null,
            ],
        ], $schedule->types('NL'));
    }

    /**
     * @param list<TaxRateEntry> $entries
     */
    private function percentages(array $entries): SellerTaxRatePercentages
    {
        return new SellerTaxRatePercentages($this->rates($entries), new DefaultSellerTaxProfile(), new MockClock(self::TODAY . ' 10:00'));
    }

    /**
     * @param list<TaxRateEntry> $entries
     */
    private function rates(array $entries): TaxRates
    {
        return new TaxRates(new InMemoryTaxRateEntries($entries), self::BUNDLED);
    }
}
