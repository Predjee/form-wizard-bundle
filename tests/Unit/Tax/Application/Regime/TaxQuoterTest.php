<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Tax\Application\Regime;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Tax\Application\Regime\CheckedTaxId;
use Yiggle\Hive\Tax\Application\Regime\NoTaxRegimeSupportsTheSeller;
use Yiggle\Hive\Tax\Application\Regime\TaxLine;
use Yiggle\Hive\Tax\Application\Regime\TaxQuote;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;
use Yiggle\Hive\Tax\Application\Regime\TaxRegimeInterface;
use Yiggle\Hive\Tax\Application\Regime\TaxRegimeRegistry;
use Yiggle\Hive\Tax\Application\Regime\TaxTransaction;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Tax\Domain\Model\TaxAddress;
use Yiggle\Hive\Tax\Domain\Model\TaxIdCheck;
use Yiggle\Hive\Tests\Support\Tax\FixedSellerTaxProfile;

final class TaxQuoterTest extends TestCase
{
    public function testTheSellersRegimeQuotesTheWholeSaleOnce(): void
    {
        $regime = new FlatRegime('US', 72500);
        $quote = new TaxQuoter(new TaxRegimeRegistry([$regime]), new FixedSellerTaxProfile('US', registeredIn: ['CA']), new MockClock('2026-12-10'))
            ->quote(new CustomerTaxProfile('US'), [self::line('a'), self::line('b')]);

        self::assertCount(1, $regime->transactions);
        self::assertSame(['a', 'b'], array_map(static fn (TaxLine $line): string => $line->key, $regime->transactions[0]->lines));
        self::assertSame(['CA'], array_map(static fn (TaxJurisdiction $j): string => $j->code(), $regime->transactions[0]->sellerRegistrations));
        self::assertSame(72500, $quote->decisionFor('b')->ratePpm);
    }

    public function testExemptLinesAndASellerWithoutTaxNeedNoRegime(): void
    {
        $regime = new FlatRegime('NL', 210000);
        $quoter = new TaxQuoter(new TaxRegimeRegistry([$regime]), new FixedSellerTaxProfile('NL'), new MockClock());

        $quote = $quoter->quote(new CustomerTaxProfile(), [self::line('exempt', TaxCategory::Exempt), self::line('taxed')]);

        self::assertSame(TaxScheme::Exempt, $quote->decisionFor('exempt')->scheme);
        self::assertSame(210000, $quote->decisionFor('taxed')->ratePpm);
        self::assertSame(['taxed'], array_map(static fn (TaxLine $line): string => $line->key, $regime->transactions[0]->lines));

        $quote = new TaxQuoter(new TaxRegimeRegistry(), new FixedSellerTaxProfile('JP', false), new MockClock())
            ->quote(new CustomerTaxProfile(), [self::line('a')]);
        self::assertSame([TaxScheme::Exempt, 'JP'], [$quote->decisionFor('a')->scheme, $quote->decisionFor('a')->jurisdiction->code()]);
    }

    public function testTheFirstRegimeSupportingTheSellerDecides(): void
    {
        $registry = new TaxRegimeRegistry([new FlatRegime('NL', 90000), new FlatRegime('US', 0), new FlatRegime('NL', 210000)]);

        self::assertSame(90000, $registry->regimeFor(TaxJurisdiction::country('NL'))->quote(self::transaction())->decisionFor('a')->ratePpm);

        $this->expectException(NoTaxRegimeSupportsTheSeller::class);
        $registry->regimeFor(TaxJurisdiction::country('JP'));
    }

    public function testOnlyCountriesWhoseRegimeTaxesPerRegionAskForTheRegion(): void
    {
        $registry = new TaxRegimeRegistry([new FlatRegime('US', 0, perRegion: true), new FlatRegime('NL', 210000), new FlatRegime('CA', 50000, perRegion: true)]);

        self::assertSame(['CA', 'US'], $registry->countriesTaxedPerRegion());
        self::assertSame([], new TaxRegimeRegistry([new FlatRegime('NL', 210000)])->countriesTaxedPerRegion());
    }

    public function testAQuoteWithoutTheLineFailsLoudly(): void
    {
        $this->expectException(\OutOfBoundsException::class);
        new TaxQuote([])->decisionFor('a');
    }

    private static function line(string $key, TaxCategory $category = TaxCategory::Standard): TaxLine
    {
        return new TaxLine($key, $category, SupplyKind::GoodsSent, 1000, true);
    }

    private static function transaction(): TaxTransaction
    {
        return new TaxTransaction(TaxJurisdiction::country('NL'), [], new CustomerTaxProfile(), new \DateTimeImmutable(), [self::line('a')]);
    }
}

/**
 * @internal
 */
final class FlatRegime implements TaxRegimeInterface
{
    /**
     * @var list<TaxTransaction>
     */
    public array $transactions = [];

    public function __construct(
        private readonly string $country,
        private readonly int $ratePpm,
        private readonly bool $perRegion = false,
    ) {
    }

    #[\Override]
    public function supports(TaxJurisdiction $seller): bool
    {
        return $seller->country === $this->country;
    }

    #[\Override]
    public function quote(TaxTransaction $transaction): TaxQuote
    {
        $this->transactions[] = $transaction;
        $decisions = [];
        foreach ($transaction->lines as $line) {
            $decisions[$line->key] = new TaxDecision($line->category, $this->ratePpm, $transaction->seller, TaxScheme::Origin, $line->supplyKind);
        }

        return new TaxQuote($decisions);
    }

    #[\Override]
    public function checkTaxId(string $taxId, SupplyKind $sold, ?TaxAddress $customer): CheckedTaxId
    {
        return new CheckedTaxId($taxId, TaxIdCheck::FormatOnly);
    }

    #[\Override]
    public function taxIdChangesTax(SupplyKind $sold): bool
    {
        return false;
    }

    #[\Override]
    public function taxesPerRegion(): bool
    {
        return $this->perRegion;
    }
}
