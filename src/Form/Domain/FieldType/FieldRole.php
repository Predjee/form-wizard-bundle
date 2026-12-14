<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * What an answer means to the bundle beyond the form itself, set per field as the `role` config key. At most one
 * field per form holds a role, and only on a field outside repeatable groups whose type offers it
 * (FieldTypeDefinitionInterface::getFieldRoles()).
 *
 * @api
 */
enum FieldRole: string
{
    case FirstName = 'first_name';
    case LastName = 'last_name';
    case BillingCountry = 'billing_country';
    case BillingRegion = 'billing_region';
    case BillingPostalCode = 'billing_postal_code';
    case BillingStreet = 'billing_street';
    case BillingCity = 'billing_city';
    case BuyerReference = 'buyer_reference';
    case CompanyName = 'company_name';
    case TaxId = 'tax_id';

    public static function fromConfig(mixed $value): ?self
    {
        return \is_string($value) ? self::tryFrom($value) : null;
    }

    /**
     * A role only tax reads: offered while the seller charges tax.
     */
    public function isForTax(): bool
    {
        return match ($this) {
            self::TaxId, self::BillingRegion => true,
            self::FirstName, self::LastName, self::BillingCountry, self::BillingPostalCode, self::BillingStreet, self::BillingCity, self::CompanyName, self::BuyerReference => false,
        };
    }

    /**
     * A role only payments read, offered when the shop part is installed.
     */
    public function isForPayments(): bool
    {
        return match ($this) {
            self::FirstName, self::LastName => false,
            self::BillingCountry, self::BillingRegion, self::BillingPostalCode, self::BillingStreet, self::BillingCity, self::CompanyName, self::TaxId, self::BuyerReference => true,
        };
    }
}
