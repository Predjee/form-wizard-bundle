<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime\OwnRates;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Tax\Application\Regime\AsTaxRegime;
use Yiggle\Hive\Tax\Application\Regime\TaxLine;
use Yiggle\Hive\Tax\Application\Regime\TaxQuote;
use Yiggle\Hive\Tax\Application\Regime\TaxRegimeInterface;
use Yiggle\Hive\Tax\Application\Regime\TaxRegimeRegistry;
use Yiggle\Hive\Tax\Application\Regime\TaxTransaction;
use Yiggle\Hive\Tax\Application\TaxRates;

/**
 * The regime of every country no other regime supports: the seller's own rate per category, for every customer.
 * It knows no cross-border rules; a seller who owes tax elsewhere needs that country's regime.
 *
 * @internal
 */
#[AsTaxRegime(self::ALIAS, priority: TaxRegimeRegistry::FALLBACK_PRIORITY)]
final readonly class OwnRatesRegime implements TaxRegimeInterface
{
    public const string ALIAS = 'own_rates';

    public function __construct(
        private TaxRates $rates = new TaxRates(),
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    #[\Override]
    public function supports(TaxJurisdiction $seller): bool
    {
        return true;
    }

    #[\Override]
    public function quote(TaxTransaction $transaction): TaxQuote
    {
        $decisions = [];
        foreach ($transaction->lines as $line) {
            $decisions[$line->key] = new TaxDecision($line->category, $this->ratePpm($line, $transaction), $transaction->seller, TaxScheme::Origin, $line->supplyKind);
        }

        return new TaxQuote($decisions);
    }

    private function ratePpm(TaxLine $line, TaxTransaction $transaction): int
    {
        if ($line->category === TaxCategory::Zero) {
            return 0;
        }

        $rate = $this->rates->rateFor($transaction->seller->country, $line->category, $transaction->date);
        if ($rate !== null) {
            return $rate->ratePpm;
        }

        // An error, not a warning: the seller's own rate is missing, so every price at this category is undercharged.
        $this->logger->error('No {category} tax rate for the seller\'s country {country} on {date}; 0% applies.', [
            'category' => $line->category->value,
            'country' => $transaction->seller->country,
            'date' => $transaction->date->format('Y-m-d'),
        ]);

        return 0;
    }
}
