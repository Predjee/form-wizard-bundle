<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Tax;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Buyers;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\CustomerTaxProfile;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SalesRegion;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldRole;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Shared\Domain\Country\EuMemberStates;

/**
 * Reads the customer's tax profile from the answers of the fields with a role (FW-988a), within what the form's
 * Payment tab allows: a form for consumers never sees a business, a form for the own country never another country.
 *
 * @internal
 */
final readonly class CustomerTaxProfileReader
{
    private const int MAX_COMPANY_NAME = 255;

    private const int MAX_VAT_NUMBER = 20;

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

        return new CustomerTaxProfile(
            country: $this->country($settings->getSalesRegion(), $answers[FieldRole::BillingCountry->value] ?? null),
            business: $business,
            companyName: $business ? $companyName : null,
            vatNumber: $business ? $vatNumber : null,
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

    private function vatNumber(mixed $answer): ?string
    {
        if (! \is_string($answer)) {
            return null;
        }

        $number = strtoupper((string) preg_replace('/[\s.\-]+/', '', $answer));
        if ($number === '' || \strlen($number) > self::MAX_VAT_NUMBER || preg_match('/^[A-Z0-9+*]+$/D', $number) !== 1) {
            return null;
        }

        return $number;
    }
}
