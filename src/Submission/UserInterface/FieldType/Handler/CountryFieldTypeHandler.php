<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Intl\Countries;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\FieldType\AbstractFieldTypeHandler;
use Yiggle\Hive\Form\Domain\FieldType\AnswerDisplayInterface;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\FieldType\FieldValueKind;
use Yiggle\Hive\Form\Domain\FieldType\FixedOptionsFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Shared\Domain\Country\EuMemberStates;
use Yiggle\Hive\Submission\Application\FieldValue\CountryName;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface;

/**
 * A country from the ISO 3166 list, stored as its two-letter code and shown in the visitor's language with the
 * EU member states first.
 *
 * @internal Built-in field type handler.
 */
#[AsFieldType(self::KEY)]
final class CountryFieldTypeHandler extends AbstractFieldTypeHandler implements WebsiteFieldTypeInterface, FixedOptionsFieldTypeInterface, PrefillableFieldTypeInterface, AnswerDisplayInterface
{
    public const string KEY = CoreFieldType::COUNTRY;

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function getValueKind(): FieldValueKind
    {
        return FieldValueKind::Options;
    }

    #[\Override]
    public function displayValue(array $config, mixed $value): mixed
    {
        return CountryName::fromValue($value);
    }

    #[\Override]
    public function getFieldRoles(): array
    {
        return [FieldRole::BillingCountry];
    }

    #[\Override]
    public function getSymfonyType(): string
    {
        return CountryType::class;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [
            [
                'name' => 'help',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.country.help',
                ],
                'colspan' => 12,
            ],
        ];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        return [
            'required' => FieldConfig::of($config)->bool('required'),
            'preferred_choices' => EuMemberStates::CODES,
            'placeholder' => $this->translator->trans('yiggle_hive.form.country.select', [], 'yiggle_hive'),
            'empty_data' => null,
            'attr' => [
                'autocomplete' => 'country',
            ],
            'help' => FieldConfig::of($config)->nullableString('help'),
        ];
    }

    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [...parent::getSupportedConditionOperators(), ConditionOperator::IsOneOf, ConditionOperator::IsNoneOf];
    }

    #[\Override]
    public function getFixedOptionValues(): array
    {
        $others = array_values(array_diff(Countries::getCountryCodes(), EuMemberStates::CODES));

        return [...EuMemberStates::CODES, ...$others];
    }

    #[\Override]
    public function getFixedOptionLabel(string $value, string $locale): string
    {
        return Countries::exists($value) ? Countries::getName($value, $locale) : $value;
    }

    #[\Override]
    public function prefillValue(array $config, string $raw): mixed
    {
        $code = strtoupper(trim($raw));

        return Countries::exists($code) ? $code : null;
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-globe';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_CHOICE;
    }
}
