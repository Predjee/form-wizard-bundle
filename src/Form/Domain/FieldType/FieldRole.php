<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\FieldType;

/**
 * What an answer means to the bundle beyond the form itself, set per field as the `role` config key. At most one
 * field per form holds a role, and only on a field of a fitting type outside repeatable groups.
 *
 * @api
 */
enum FieldRole: string
{
    case BillingCountry = 'billing_country';
    case CompanyName = 'company_name';
    case VatNumber = 'vat_number';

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
            self::CompanyName, self::VatNumber => $fieldType === CoreFieldType::TEXT,
        };
    }
}
