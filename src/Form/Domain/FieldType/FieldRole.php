<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * What an answer means to the bundle beyond the form itself, set per field as the `role` config key. At most one
 * field per form holds a role, and only on a field of a fitting type outside repeatable groups.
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
    case CompanyName = 'company_name';
    case TaxId = 'tax_id';

    public static function fromConfig(mixed $value): ?self
    {
        return \is_string($value) ? self::tryFrom($value) : null;
    }

    /**
     * @return list<self>
     */
    public static function forType(string $fieldType): array
    {
        return array_values(array_filter(self::cases(), static fn (self $role): bool => $role->fitsType($fieldType)));
    }

    public function fitsType(string $fieldType): bool
    {
        return match ($this) {
            self::BillingCountry => $fieldType === CoreFieldType::COUNTRY,
            self::FirstName, self::LastName, self::CompanyName, self::TaxId, self::BillingRegion, self::BillingPostalCode => $fieldType === CoreFieldType::TEXT,
        };
    }

    /**
     * A role only payments read, offered when the shop part is installed.
     */
    public function isForPayments(): bool
    {
        return match ($this) {
            self::FirstName, self::LastName => false,
            self::BillingCountry, self::BillingRegion, self::BillingPostalCode, self::CompanyName, self::TaxId => true,
        };
    }
}
