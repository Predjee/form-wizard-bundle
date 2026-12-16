<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime\EuVat;

use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Shared\Domain\Country\EuMemberStates;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Tax\Application\Regime\AsTaxRegime;
use Yiggle\Hive\Tax\Application\Regime\CheckedTaxId;
use Yiggle\Hive\Tax\Application\Regime\TaxQuote;
use Yiggle\Hive\Tax\Application\Regime\TaxRegimeInterface;
use Yiggle\Hive\Tax\Application\Regime\TaxTransaction;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Tax\Domain\Model\TaxAddress;
use Yiggle\Hive\Tax\Domain\Model\TaxIdCheck;
use Yiggle\Hive\Tax\Domain\Model\VatNumber;

/**
 * EU VAT for a seller established in a member state, decided per line by the place-of-supply rules.
 *
 * @internal
 */
#[AsTaxRegime(self::ALIAS)]
final readonly class EuVatRegime implements TaxRegimeInterface
{
    public const string ALIAS = 'eu_vat';

    public const string TAX_NAME = 'vat';

    public function __construct(
        private EuVatRules $rules = new EuVatRules(),
        private ?ShopSettingsRepositoryInterface $settings = null,
        private ?VatNumberVerifier $verifier = null,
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
                validVatNumber: self::hasValidVatNumber($customer),
                supplyKind: $line->supplyKind,
                sellerAboveEuThreshold: $aboveThreshold,
                sellerRegisteredOutsideEu: $registeredOutsideEu,
            ));
        }

        return new TaxQuote($decisions);
    }

    /**
     * Only a number in the format of an EU member state counts. Where it cannot change the VAT it only goes on the
     * invoice, and only a number the customer's own country issued can be reverse charged: the register is asked for
     * that one alone.
     */
    #[\Override]
    public function checkTaxId(string $taxId, SupplyKind $sold, ?TaxAddress $customer): ?CheckedTaxId
    {
        $number = VatNumber::fromPrefixed($taxId);
        if ($number === null) {
            return null;
        }

        $asksRegister = $sold->dependsOnVatNumber() && ($customer === null || $number->country() === $customer->country);

        return new CheckedTaxId($number->value, $asksRegister && $this->verifier !== null ? $this->verifier->verify($number) : TaxIdCheck::FormatOnly);
    }

    /**
     * A reverse charge needs the number; for admission and goods collected the VAT never depends on it.
     */
    #[\Override]
    public function taxesPerRegion(): bool
    {
        return false;
    }

    #[\Override]
    public function taxIdChangesTax(SupplyKind $sold): bool
    {
        return $sold->dependsOnVatNumber();
    }

    /**
     * A business with a number its own country issued, which the register did not leave unchecked or reject.
     */
    private static function hasValidVatNumber(CustomerTaxProfile $customer): bool
    {
        if (! $customer->business || $customer->taxId === null || ! $customer->taxIdCheck->counts()) {
            return false;
        }

        return VatNumber::fromPrefixed($customer->taxId)?->country() === $customer->country;
    }
}
