<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime\EuVat;

use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Shared\Domain\Country\EuMemberStates;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Tax\Application\Regime\AsTaxRegime;
use Yiggle\Hive\Tax\Application\Regime\TaxQuote;
use Yiggle\Hive\Tax\Application\Regime\TaxRegimeInterface;
use Yiggle\Hive\Tax\Application\Regime\TaxTransaction;

/**
 * EU VAT for a seller established in a member state, decided per line by the place-of-supply rules.
 *
 * @internal
 */
#[AsTaxRegime(self::ALIAS)]
final readonly class EuVatRegime implements TaxRegimeInterface
{
    public const string ALIAS = 'eu_vat';

    public function __construct(
        private EuVatRules $rules = new EuVatRules(),
        private ?ShopSettingsRepositoryInterface $settings = null,
    ) {
    }

    #[\Override]
    public function supports(TaxJurisdiction $seller): bool
    {
        return EuMemberStates::contains($seller->country);
    }

    #[\Override]
    public function quote(TaxTransaction $transaction): TaxQuote
    {
        $aboveThreshold = $this->settings?->find()?->isAboveEuThreshold() ?? false;
        $registeredOutsideEu = array_values(array_unique(array_filter(
            array_map(static fn (TaxJurisdiction $registration): string => $registration->country, $transaction->sellerRegistrations),
            static fn (string $country): bool => ! EuMemberStates::contains($country),
        )));
        $customer = $transaction->customer;

        $decisions = [];
        foreach ($transaction->lines as $line) {
            $decisions[$line->key] = $this->rules->decide(new EuVatQuestion(
                category: $line->category,
                sellerCountry: $transaction->seller->country,
                date: $transaction->date,
                customerCountry: $customer->country,
                business: $customer->business,
                validVatNumber: $customer->hasValidVatNumber(),
                supplyKind: $line->supplyKind,
                sellerAboveEuThreshold: $aboveThreshold,
                sellerRegisteredOutsideEu: $registeredOutsideEu,
            ));
        }

        return new TaxQuote($decisions);
    }
}
