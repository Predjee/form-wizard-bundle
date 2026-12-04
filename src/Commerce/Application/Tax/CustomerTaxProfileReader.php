<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Tax;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Buyers;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\CustomerTaxProfile;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SalesRegion;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\VatNumberCheck;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\VatNumber;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldRole;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Shared\Domain\Country\EuMemberStates;

/**
 * Reads the customer's tax profile from the answers of the fields with a role (FW-988a), within what the form's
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
    ) {
    }

    /**
     * @param array<string, mixed> $visibleData answers keyed by step uuid, hidden fields already removed
     */
    public function read(WizardFormInterface $form, PaymentSettings $settings, array $visibleData): CustomerTaxProfile
    {
        $answers = $this->answersByRole($form, $visibleData);
        $companyName = $this->companyName($answers[FieldRole::CompanyName->value] ?? null);
        $vatNumber = $this->vatNumber($answers[FieldRole::VatNumber->value] ?? null);

        $business = match ($settings->getBuyers()) {
            Buyers::Consumers => false,
            Buyers::Businesses => true,
            Buyers::ConsumersAndBusinesses => $companyName !== null || $vatNumber !== null,
        };

        $country = $this->country($settings->getSalesRegion(), $answers[FieldRole::BillingCountry->value] ?? null);
        $check = VatNumberCheck::FormatOnly;
        if ($business && $vatNumber !== null && $this->verifier !== null && $vatNumber->country() === $country) {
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
    private function answersByRole(WizardFormInterface $form, array $visibleData): array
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
     * Only an EU country counts when the form sells in the EU: any other answer falls back to the seller's country,
     * so picking a far-away country never removes the VAT.
     */
    private function country(SalesRegion $region, mixed $answer): ?string
    {
        if ($region !== SalesRegion::EuropeanUnion || ! \is_string($answer)) {
            return null;
        }

        return EuMemberStates::contains($answer) ? $answer : null;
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
