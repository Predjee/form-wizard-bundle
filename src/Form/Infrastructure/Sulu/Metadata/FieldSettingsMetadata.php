<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Pricing\TaxRatePercentagesInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * The settings the bundle adds to every field type in the form builder, next to the properties a handler declares:
 * width, name and label, whether it is required and mailed, its VAT, the source of its options, its role and how a
 * link can fill it in.
 *
 * @internal
 */
final readonly class FieldSettingsMetadata
{
    private const array WIDTHS = [
        '12' => '100%',
        '9' => '75%',
        '8' => '66%',
        '6' => '50%',
        '4' => '33%',
        '3' => '25%',
    ];

    private const array INPUT_CHECKBOXES = [
        'required' => 'yiggle_hive.form.field.required',
        'includeInAdminMail' => 'yiggle_hive.form.field.include_in_admin_mail',
        'includeInCustomerMail' => 'yiggle_hive.form.field.include_in_customer_mail',
    ];

    public function __construct(
        private TranslatorInterface $translator,
        private TaxRatePercentagesInterface $taxRates,
    ) {
    }

    public function addCommon(FormMetadata $typeForm, string $locale, bool $takesInput): void
    {
        $width = $this->select('width', 'yiggle_hive.form.field.width', self::WIDTHS, $locale, 12, translateTitles: false);
        $typeForm->addItem($width);

        $labels = [
            'name' => 'yiggle_hive.form.field.name',
            'label' => $takesInput ? 'yiggle_hive.form.field.question' : 'yiggle_hive.form.field.label',
        ];
        foreach ($labels as $name => $labelKey) {
            $field = new FieldMetadata($name);
            $field->setType('text_line');
            $field->setLabel($this->trans($labelKey, $locale), $locale);
            $field->setRequired(true);
            $field->setColSpan(6);
            $typeForm->addItem($field);
        }

        if (! $takesInput) {
            return;
        }
        foreach (self::INPUT_CHECKBOXES as $name => $labelKey) {
            $typeForm->addItem($this->checkbox($name, $labelKey, $locale, 4));
        }
    }

    public function addVat(FormMetadata $typeForm, string $locale): void
    {
        $percentages = $this->taxRates->current();
        $labels = [];
        foreach (['', ...array_map(static fn (TaxCategory $category): string => $category->value, TaxCategory::cases())] as $value) {
            if ($value === TaxCategory::SecondReduced->value && ! isset($percentages[$value])) {
                continue;
            }
            $label = $this->trans('yiggle_hive.form.field.tax.' . ($value === '' ? 'none' : $value), $locale);
            $labels[$value] = isset($percentages[$value])
                ? $this->translator->trans('yiggle_hive.form.field.tax.with_rate', [
                    '%label%' => $label,
                    '%rate%' => $percentages[$value],
                ], 'admin', $locale)
                : $label;
        }
        $typeForm->addItem($this->select(TaxCategory::CONFIG_KEY, 'yiggle_hive.form.field.tax.rate', $labels, $locale, 6, translateTitles: false));

        $exclusive = $this->checkbox(TaxCategory::PRICES_EXCLUDE_TAX_KEY, 'yiggle_hive.form.field.tax.excludes', $locale, 6);
        $exclusive->setDisabledCondition(\sprintf('!%1$s || %1$s == "%2$s" || %1$s == "%3$s"', TaxCategory::CONFIG_KEY, TaxCategory::Exempt->value, TaxCategory::Zero->value));
        $typeForm->addItem($exclusive);
    }

    /**
     * @param array<string, string> $sources label translation keys by source key
     */
    public function addOptionSource(FormMetadata $typeForm, array $sources, string $locale): void
    {
        $source = $this->select('optionSource', 'yiggle_hive.form.field.option_source.label', [
            '' => 'yiggle_hive.form.field.option_source.none',
            ...$sources,
        ], $locale, 12);
        $source->setDescription($this->trans('yiggle_hive.form.field.option_source.info', $locale), $locale);
        $typeForm->addItem($source);
    }

    /**
     * @param list<FieldRole> $roles
     */
    public function addRole(FormMetadata $typeForm, array $roles, string $locale): void
    {
        $labels = [];
        foreach (['', ...array_map(static fn (FieldRole $role): string => $role->value, $roles)] as $value) {
            $labels[$value] = 'yiggle_hive.form.field.role.' . ($value === '' ? 'none' : $value);
        }
        $role = $this->select('role', 'yiggle_hive.form.field.role.label', $labels, $locale, 12);
        $role->setDescription($this->trans('yiggle_hive.form.field.role.info', $locale), $locale);
        $typeForm->addItem($role);
    }

    public function addPrefill(FormMetadata $typeForm, string $locale, bool $lockable): void
    {
        $param = new FieldMetadata('prefillParam');
        $param->setType('text_line');
        $param->setLabel($this->trans('yiggle_hive.form.field.prefill.param', $locale), $locale);
        $param->setDescription($this->trans('yiggle_hive.form.field.prefill.param_info', $locale), $locale);
        $param->setColSpan(6);
        $typeForm->addItem($param);

        if ($lockable) {
            $locked = $this->checkbox('prefillLocked', 'yiggle_hive.form.field.prefill.locked', $locale, 6);
            $locked->setDisabledCondition('!prefillParam');
            $typeForm->addItem($locked);
        }
    }

    /**
     * A checkbox label next to the box wraps inside its column; a field label above narrow columns overlaps the next one.
     */
    public static function inlineLabel(string $label, string $locale): OptionMetadata
    {
        $option = new OptionMetadata();
        $option->setName('label');
        $option->setTitle($label, $locale);

        return $option;
    }

    private function checkbox(string $name, string $labelKey, string $locale, int $colSpan): FieldMetadata
    {
        $checkbox = new FieldMetadata($name);
        $checkbox->setType('checkbox');
        $checkbox->addOption(self::inlineLabel($this->trans($labelKey, $locale), $locale));
        $checkbox->setColSpan($colSpan);

        return $checkbox;
    }

    /**
     * @param array<array-key, string> $titles option title, or its translation key, by value; numeric values stay
     *                                         integers, as the stored widths are
     */
    private function select(string $name, string $labelKey, array $titles, string $locale, int $colSpan, bool $translateTitles = true): FieldMetadata
    {
        $values = new OptionMetadata();
        $values->setName('values');
        $values->setType('collection');
        foreach ($titles as $value => $title) {
            $option = new OptionMetadata();
            $option->setName($value);
            $option->setTitle($translateTitles ? $this->trans($title, $locale) : $title, $locale);
            $values->addValueOption($option);
        }

        $select = new FieldMetadata($name);
        $select->setType('single_select');
        $select->setLabel($this->trans($labelKey, $locale), $locale);
        $select->setColSpan($colSpan);
        $select->addOption($values);

        return $select;
    }

    private function trans(string $key, string $locale): string
    {
        return $this->translator->trans($key, [], 'admin', $locale);
    }
}
