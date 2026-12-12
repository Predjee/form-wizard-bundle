<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Tax\Application\Regime\OwnRates;

use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Tax\Application\Regime\EuVat\EuVatRegime;
use Yiggle\Hive\Tax\Application\Regime\OwnRates\OwnRatesRegime;
use Yiggle\Hive\Tax\Application\Regime\TaxLine;
use Yiggle\Hive\Tax\Application\Regime\TaxRegimeRegistry;
use Yiggle\Hive\Tax\Application\Regime\TaxTransaction;
use Yiggle\Hive\Tax\Application\TaxRates;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Tax\Domain\Model\TaxRateEntry;
use Yiggle\Hive\Tests\Support\Tax\InMemoryTaxRateEntries;

final class OwnRatesRegimeTest extends TestCase
{
    public function testEveryCustomerPaysTheSellersOwnRate(): void
    {
        $quote = $this->regime()->quote($this->transaction(TaxJurisdiction::subdivision('US', 'NY'), 'DE', [
            new TaxLine('ticket', TaxCategory::Standard, SupplyKind::Digital, 10000, false),
            new TaxLine('book', TaxCategory::Zero, SupplyKind::GoodsSent, 2000, true),
        ]));

        $ticket = $quote->decisionFor('ticket');
        self::assertSame([88750, 'US-NY', TaxScheme::Origin, SupplyKind::Digital], [$ticket->ratePpm, $ticket->jurisdiction->code(), $ticket->scheme, $ticket->supplyKind]);
        self::assertSame([0, TaxScheme::Origin], [$quote->decisionFor('book')->ratePpm, $quote->decisionFor('book')->scheme]);
    }

    public function testAMissingRateChargesNothingAndLogsAnError(): void
    {
        $logger = new class() extends AbstractLogger {
            /**
             * @var list<string>
             */
            public array $levels = [];

            #[\Override]
            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->levels[] = \is_string($level) ? $level : 'unknown';
            }
        };
        $regime = new OwnRatesRegime(new TaxRates(new InMemoryTaxRateEntries([]), []), $logger);

        $decision = $regime->quote($this->transaction(TaxJurisdiction::country('JP'), null, [
            new TaxLine('a', TaxCategory::Reduced, SupplyKind::GoodsSent, 1000, true),
        ]))->decisionFor('a');

        self::assertSame(0, $decision->ratePpm);
        self::assertSame(['error'], $logger->levels);
    }

    public function testItDecidesForEveryCountryNoOtherRegimeSupports(): void
    {
        $registry = new TaxRegimeRegistry([new EuVatRegime(), $this->regime()]);

        self::assertInstanceOf(EuVatRegime::class, $registry->regimeFor(TaxJurisdiction::country('NL')));
        self::assertInstanceOf(OwnRatesRegime::class, $registry->regimeFor(TaxJurisdiction::country('AU')));
    }

    private function regime(): OwnRatesRegime
    {
        return new OwnRatesRegime(new TaxRates(new InMemoryTaxRateEntries([
            new TaxRateEntry('US', TaxCategory::Standard, 88750, new \DateTimeImmutable('2026-01-01')),
        ]), []));
    }

    /**
     * @param non-empty-list<TaxLine> $lines
     */
    private function transaction(TaxJurisdiction $seller, ?string $customer, array $lines): TaxTransaction
    {
        return new TaxTransaction($seller, [], new CustomerTaxProfile($customer), new \DateTimeImmutable('2026-12-10'), $lines);
    }
}
