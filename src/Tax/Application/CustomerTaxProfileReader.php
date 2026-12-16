<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application;

use Symfony\Component\Intl\Countries;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\FieldType\RoleAnswers;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Tax\Domain\Model\TaxAddress;
use Yiggle\Hive\Tax\Domain\Model\TaxIdCheck;

/**
 * Reads the customer's tax profile from the answers of the fields with a role, within who buys and where the form
 * sells: a form for consumers never sees a business, a form for the own country never another country. Any existing
 * country counts once the form sells abroad; whose tax applies is the regime's decision. The tax id is read and
 * checked by the regime of the seller's country; one it does not know is left out.
 *
 * @internal
 */
final readonly class CustomerTaxProfileReader
{
    private const int MAX_COMPANY_NAME = 255;

    public function __construct(
        private TaxQuoter $taxes = new TaxQuoter(),
    ) {
    }

    /**
     * @param array<string, mixed> $visibleData answers keyed by step uuid, hidden fields already removed
     */
    public function read(FormInterface $form, Sales $sales, array $visibleData): CustomerTaxProfile
    {
        $answers = RoleAnswers::of($form, $visibleData);
        $companyName = $answers->text(FieldRole::CompanyName, self::MAX_COMPANY_NAME);
        $taxIdAnswer = $answers->text(FieldRole::TaxId, CustomerTaxProfile::MAX_TAX_ID_LENGTH * 2);

        $address = $this->address($sales, $answers);
        $taxId = $this->taxes->chargesTax() && $sales->buyers->includesBusinesses() && $taxIdAnswer !== null
            ? $this->taxes->checkTaxId($taxIdAnswer, $sales->kinds, $address)
            : null;
        $business = match ($sales->buyers) {
            Buyers::Consumers => false,
            Buyers::Businesses => true,
            Buyers::ConsumersAndBusinesses => $companyName !== null || $taxId !== null,
        };

        return new CustomerTaxProfile(
            country: $address?->country,
            business: $business,
            companyName: $business ? $companyName : null,
            taxId: $taxId?->value,
            taxIdCheck: $taxId->check ?? TaxIdCheck::NotGiven,
            subdivision: $address?->subdivision,
            postalCode: $address?->postalCode,
        );
    }

    private function address(Sales $sales, RoleAnswers $answers): ?TaxAddress
    {
        $country = $answers->answer(FieldRole::BillingCountry);
        if (! $sales->isAbroad() || ! \is_string($country) || preg_match('/^[A-Z]{2}$/D', $country) !== 1 || ! Countries::exists($country)) {
            return null;
        }

        $subdivision = strtoupper($answers->text(FieldRole::BillingRegion, 3) ?? '');
        $postalCode = $answers->text(FieldRole::BillingPostalCode, TaxAddress::MAX_POSTAL_CODE_LENGTH);

        return new TaxAddress($country, preg_match('/^[A-Z0-9]{1,3}$/D', $subdivision) === 1 ? $subdivision : null, $postalCode);
    }
}
