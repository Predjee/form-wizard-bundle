<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application;

use Symfony\Component\Intl\Countries;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;
use Yiggle\Hive\Tax\Domain\Model\TaxAddress;
use Yiggle\Hive\Tax\Domain\Model\TaxIdCheck;

/**
 * Reads the customer's tax profile from the answers of the fields with a role, within what the form's Payment tab
 * allows: a form for consumers never sees a business, a form for the own country never another country. Any existing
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
    public function read(FormInterface $form, PaymentSettings $settings, array $visibleData): CustomerTaxProfile
    {
        $answers = $this->answersByRole($form, $visibleData);
        $companyName = self::text($answers[FieldRole::CompanyName->value] ?? null, self::MAX_COMPANY_NAME);
        $taxIdAnswer = self::text($answers[FieldRole::TaxId->value] ?? null, CustomerTaxProfile::MAX_TAX_ID_LENGTH * 2);

        $address = $this->address($settings, $answers);
        $taxId = $settings->getBuyers() !== Buyers::Consumers && $taxIdAnswer !== null
            ? $this->taxes->checkTaxId($taxIdAnswer, $settings->getSupplyKind(), $address)
            : null;
        $business = match ($settings->getBuyers()) {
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
     * @param array<string, mixed> $answers
     */
    private function address(PaymentSettings $settings, array $answers): ?TaxAddress
    {
        $country = $answers[FieldRole::BillingCountry->value] ?? null;
        if ($settings->getSalesRegion() !== SalesRegion::Abroad || ! \is_string($country) || preg_match('/^[A-Z]{2}$/D', $country) !== 1 || ! Countries::exists($country)) {
            return null;
        }

        $subdivision = strtoupper(self::text($answers[FieldRole::BillingRegion->value] ?? null, 3) ?? '');
        $postalCode = self::text($answers[FieldRole::BillingPostalCode->value] ?? null, TaxAddress::MAX_POSTAL_CODE_LENGTH);

        return new TaxAddress($country, preg_match('/^[A-Z0-9]{1,3}$/D', $subdivision) === 1 ? $subdivision : null, $postalCode);
    }

    private static function text(mixed $answer, int $limit): ?string
    {
        if (! \is_string($answer) || trim($answer) === '') {
            return null;
        }

        return mb_substr(trim($answer), 0, $limit);
    }
}
