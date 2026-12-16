<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Order;

use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\FieldType\RoleAnswers;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Domain\Model\BillingDetails;

/**
 * Reads the billing details an invoice is made out to from the answers of the fields with a role. Only a business
 * buyer's reference is kept: a consumer has none to give.
 *
 * @internal
 */
final readonly class BillingDetailsReader
{
    /**
     * @param array<string, mixed> $visibleData answers keyed by step uuid, hidden fields already removed
     */
    public function read(FormInterface $form, array $visibleData, bool $business): BillingDetails
    {
        $answers = RoleAnswers::of($form, $visibleData);
        $name = trim(implode(' ', array_filter([
            $answers->text(FieldRole::FirstName, BillingDetails::MAX_NAME_LENGTH),
            $answers->text(FieldRole::LastName, BillingDetails::MAX_NAME_LENGTH),
        ])));

        return new BillingDetails(
            name: $name === '' ? null : mb_substr($name, 0, BillingDetails::MAX_NAME_LENGTH),
            street: $answers->text(FieldRole::BillingStreet, BillingDetails::MAX_STREET_LENGTH),
            postalCode: $answers->text(FieldRole::BillingPostalCode, BillingDetails::MAX_POSTAL_CODE_LENGTH),
            city: $answers->text(FieldRole::BillingCity, BillingDetails::MAX_CITY_LENGTH),
            reference: $business ? $answers->text(FieldRole::BuyerReference, BillingDetails::MAX_REFERENCE_LENGTH) : null,
        );
    }
}
