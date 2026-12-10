<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application;

use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Shared\Domain\Country\EuMemberStates;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;
use Yiggle\Hive\Tax\Domain\Model\VatNumber;
use Yiggle\Hive\Tax\Domain\Model\VatNumberCheck;

/**
 * Reads the customer's tax profile from the answers of the fields with a role, within what the form's
 * Payment tab allows: a form for consumers never sees a business, a form for the own country never another country.
 * Only a VAT number in its issuing state's format counts; when the shop checks numbers, the EU VAT register is asked
 * for a number of the customer's own country, the only one a reverse charge can follow from.
 *
 * @internal
 */
final readonly class CustomerTaxProfileReader
{
    private const int MAX_COMPANY_NAME = 255;

    public function __construct(
        private ?VatNumberVerifier $verifier = null,
        private SellerTaxProfileInterface $seller = new DefaultSellerTaxProfile(),
    ) {
    }

    /**
     * @param array<string, mixed> $visibleData answers keyed by step uuid, hidden fields already removed
     */
    public function read(FormInterface $form, PaymentSettings $settings, array $visibleData): CustomerTaxProfile
    {
        $answers = $this->answersByRole($form, $visibleData);
        $companyName = $this->companyName($answers[FieldRole::CompanyName->value] ?? null);
        $vatNumber = $this->vatNumber($answers[FieldRole::VatNumber->value] ?? null);

        $business = match ($settings->getBuyers()) {
            Buyers::Consumers => false,
            Buyers::Businesses => true,
            Buyers::ConsumersAndBusinesses => $companyName !== null || $vatNumber !== null,
        };

        $country = $this->country($settings, $answers[FieldRole::BillingCountry->value] ?? null);
        $check = VatNumberCheck::FormatOnly;
        // Where a VAT number cannot change the VAT it only goes on the invoice, so the register is not asked.
        $changesVat = $settings->getSupplyKind()->dependsOnVatNumber();
        if ($business && $changesVat && $vatNumber !== null && $this->verifier !== null && $vatNumber->country() === $country) {
            $verified = $this->verifier->verify($vatNumber);
            if ($verified === null) {
                $vatNumber = null;
            } else {
                $check = $verified;
            }
        }

        return new CustomerTaxProfile(
            country: $country,
            business: $business,
            companyName: $business ? $companyName : null,
            vatNumber: $business ? $vatNumber?->value : null,
            vatNumberCheck: $check,
        );
    }

    /**
     * @param array<string, mixed> $visibleData
     * @return array<string, mixed> answer per role value
     */
    private function answersByRole(FormInterface $form, array $visibleData): array
    {
        $answers = [];
        foreach ($form->getSteps() as $step) {
            $stepData = $visibleData[$step->getUuid()] ?? null;
            if (! \is_array($stepData)) {
                continue;
            }
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $role = FieldRole::fromConfig($field->getConfig()['role'] ?? null);
                if ($role !== null && $role->fitsType($field->getType()) && \array_key_exists($field->getName(), $stepData)) {
                    $answers[$role->value] ??= $stepData[$field->getName()];
                }
            }
        }

        return $answers;
    }

    /**
     * Only an EU country counts when the form sells in the EU, or one outside it where the seller charges VAT on what
     * the form sells: any other answer falls back to the seller's country, so picking a far-away country never removes
     * the VAT.
     */
    private function country(PaymentSettings $settings, mixed $answer): ?string
    {
        if ($settings->getSalesRegion() !== SalesRegion::EuropeanUnion || ! \is_string($answer)) {
            return null;
        }
        if (EuMemberStates::contains($answer)) {
            return $answer;
        }

        $taxedWhereRegistered = \in_array($settings->getSupplyKind(), SupplyKind::taxedWhereRegisteredOutsideEu(), true);

        return $taxedWhereRegistered && $this->sellerRegisteredIn($answer) ? $answer : null;
    }

    private function sellerRegisteredIn(string $country): bool
    {
        return array_any($this->seller->registrations(), fn (\Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction $registration): bool => $registration->country === $country);
    }

    private function companyName(mixed $answer): ?string
    {
        if (! \is_string($answer) || trim($answer) === '') {
            return null;
        }

        return mb_substr(trim($answer), 0, self::MAX_COMPANY_NAME);
    }

    private function vatNumber(mixed $answer): ?VatNumber
    {
        return \is_string($answer) ? VatNumber::fromPrefixed($answer) : null;
    }
}
