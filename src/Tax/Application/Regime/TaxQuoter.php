<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Tax\Application\DefaultSellerTaxProfile;
use Yiggle\Hive\Tax\Application\SellerTaxProfileInterface;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Tax\Domain\Model\TaxAddress;

/**
 * Decides the tax of one sale and reads a customer's tax id, both by the regime of the seller's country. What holds in every country is decided here: a seller who charges no tax and an
 * exempt price are exempt. The regime of the seller's country decides the other lines, in one quote.
 *
 * @internal
 */
final readonly class TaxQuoter
{
    public function __construct(
        private TaxRegimeRegistry $regimes = new TaxRegimeRegistry(),
        private SellerTaxProfileInterface $seller = new DefaultSellerTaxProfile(),
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    public function checkTaxId(string $taxId, SupplyKind $sold, ?TaxAddress $customer = null): ?CheckedTaxId
    {
        return $this->regime()->checkTaxId($taxId, $sold, $customer);
    }

    public function taxIdChangesTax(SupplyKind $sold): bool
    {
        return $this->regime()->taxIdChangesTax($sold);
    }

    /**
     * The alias the seller's regime is registered under.
     */
    public function regimeAlias(): string
    {
        return $this->regimes->aliasFor($this->seller->getJurisdiction());
    }

    /**
     * @param list<TaxLine> $lines
     */
    public function quote(CustomerTaxProfile $customer, array $lines): TaxQuote
    {
        $seller = $this->seller->getJurisdiction();
        $exempt = [];
        $taxable = [];
        foreach ($lines as $line) {
            if (! $this->seller->chargesTax() || $line->category === TaxCategory::Exempt) {
                $exempt[$line->key] = new TaxDecision($line->category, 0, $seller, TaxScheme::Exempt, $line->supplyKind);
            } else {
                $taxable[] = $line;
            }
        }

        $quote = new TaxQuote($exempt);
        if ($taxable === []) {
            return $quote;
        }

        $transaction = new TaxTransaction($seller, $this->seller->registrations(), $customer, $this->clock->now(), $taxable);

        return $quote->with($this->regime()->quote($transaction));
    }

    private function regime(): TaxRegimeInterface
    {
        return $this->regimes->regimeFor($this->seller->getJurisdiction());
    }
}
