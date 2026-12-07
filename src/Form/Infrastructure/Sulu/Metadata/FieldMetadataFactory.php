<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\FormWizardBundle\Form\Application\Pricing\NoTaxRatePercentages;
use Yiggle\FormWizardBundle\Form\Application\Pricing\TaxRatePercentagesInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\DisplayOnlyFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldRole;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PriceAwareFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\WizardFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;

/**
 * @phpstan-type SuluParam array{name: string, type?: string, value?: mixed}
 * @phpstan-type SuluPropertyMeta array{title?: string}
 * @phpstan-type SuluPropertyConfig array{
 *   name?: string,
 *   type?: string,
 *   colspan?: int,
 *   meta?: SuluPropertyMeta,
 *   visibleCondition?: string,
 *   disabledCondition?: string,
 *   params?: list<SuluParam>,
 *   types?: array<string, array{meta?: SuluPropertyMeta, properties?: list<mixed>}>
 * }
 *
 * @internal
 */
final readonly class FieldMetadataFactory
{
    /**
     * Price inputs of the *_with_price field types; hidden when commerce is disabled.
     */
    private const array PRICE_PROPERTIES = ['price', 'receiptLabel'];

    public function __construct(
        private WizardFieldTypeRegistryInterface $registry,
        private TranslatorInterface $translator,
        private ConditionFieldMetadataFactory $conditionFields,
        private CommerceFeature $commerce,
        private TaxRatePercentagesInterface $taxRates = new NoTaxRatePercentages(),
        private OptionSourceRegistry $optionSources = new OptionSourceRegistry(),
    ) {
    }

    public function createFromHandler(string $key, WizardFieldTypeHandlerInterface $handler, string $locale, bool $prefillable = true): FormMetadata
    {
        $fieldType = new FormMetadata();
        $fieldType->setKey($key);

        $fieldType->setTitle(
            $this->translator->trans('yiggle_form_wizard.form.field.type.' . $key, [], 'admin', $locale),
            $locale
        );

        $this->addCommonFields($fieldType, $locale, ! $handler instanceof DisplayOnlyFieldTypeInterface);

        // Row fields are stored inside their group, not as fields of their own, so only a form's fields take sources.
        $sources = $prefillable && $key === CoreFieldType::CHOICE_WITH_PRICE ? $this->optionSources->labels() : [];
        foreach ($handler->getSuluProperties() as $propertyConfig) {
            if ($sources !== [] && ($propertyConfig['name'] ?? null) === 'options') {
                $this->addOptionSourceField($fieldType, $sources, $locale);
                $propertyConfig['disabledCondition'] = 'optionSource != null && optionSource != ""';
            }
            $this->mapPropertyToMetadata($fieldType, $propertyConfig, $locale);
        }

        if ($handler instanceof PriceAwareFieldTypeHandlerInterface && $this->commerce->isEnabled()) {
            $this->addVatFields($fieldType, $locale);
        }

        if ($prefillable && $this->commerce->isEnabled() && FieldRole::forType($key) !== []) {
            $this->addRoleField($fieldType, FieldRole::forType($key), $locale);
        }

        if ($prefillable && $handler instanceof PrefillableFieldTypeInterface) {
            $this->addPrefillFields($fieldType, $locale, $key !== CoreFieldType::HIDDEN);
        }

        return $fieldType;
    }

    /**
     * @param SuluPropertyConfig $config
     */
    public function mapPropertyToMetadata(FormMetadata $parent, array $config, string $locale): void
    {
        $name = $config['name'] ?? null;
        if (! $name || (! $this->commerce->isEnabled() && \in_array($name, self::PRICE_PROPERTIES, true))) {
            return;
        }

        $field = new FieldMetadata((string) $name);
        $field->setType($config['type'] ?? 'text_line');
        $field->setColSpan((int) ($config['colspan'] ?? 12));

        $labelKey = $config['meta']['title'] ?? ('yiggle_form_wizard.form.field.' . $name);
        $label = $this->translator->trans($labelKey, [], 'admin', $locale);
        if ($field->getType() === 'checkbox') {
            $field->addOption($this->inlineLabel($label, $locale));
        } else {
            $field->setLabel($label, $locale);
        }

        if (isset($config['visibleCondition'])) {
            $field->setVisibleCondition((string) $config['visibleCondition']);
        }
        if (isset($config['disabledCondition'])) {
            $field->setDisabledCondition((string) $config['disabledCondition']);
        }
        if (isset($config['params'])) {
            $this->applyParams($field, $config['params'], $locale);
        }

        if ($field->getType() === 'block' && isset($config['types'])) {
            if (! empty($config['types'])) {
                $firstTypeKey = array_key_first($config['types']);
                $field->setDefaultType((string) $firstTypeKey);
            }
            foreach ($config['types'] as $typeName => $typeConfig) {
                if ($this->registry->has((string) $typeName)) {
                    $type = $this->createFromHandler((string) $typeName, $this->registry->get((string) $typeName), $locale, $name !== 'rowFields');
                    if ($name === 'rowFields') {
                        $type->addItem($this->conditionFields->createConditionField('row', $locale));
                    }
                } else {
                    $type = $this->createCustomType((string) $typeName, $typeConfig, $locale);
                    if ($name === 'options') {
                        $type->addItem($this->conditionFields->createConditionField('option', $locale));
                    }
                }
                $field->addType($type);
            }
        }

        $parent->addItem($field);
    }

    private function addCommonFields(FormMetadata $typeForm, string $locale, bool $takesInput = true): void
    {
        $width = new FieldMetadata('width');
        $width->setType('single_select');
        $width->setLabel($this->translator->trans('yiggle_form_wizard.form.field.width', [], 'admin', $locale), $locale);
        $width->setColSpan(12);
        $width->addOption($this->createWidthOptions($locale));
        $typeForm->addItem($width);

        $nameField = new FieldMetadata('name');
        $nameField->setType('text_line');
        $nameField->setLabel($this->translator->trans('yiggle_form_wizard.form.field.name', [], 'admin', $locale), $locale);
        $nameField->setRequired(true);
        $nameField->setColSpan(6);
        $typeForm->addItem($nameField);

        $labelField = new FieldMetadata('label');
        $labelField->setType('text_line');
        $labelField->setLabel($this->translator->trans('yiggle_form_wizard.form.field.label', [], 'admin', $locale), $locale);
        $labelField->setRequired(true);
        $labelField->setColSpan(6);
        $typeForm->addItem($labelField);

        if (! $takesInput) {
            return;
        }

        $checkboxes = [
            'required' => 'yiggle_form_wizard.form.field.required',
            'includeInAdminMail' => 'yiggle_form_wizard.form.field.include_in_admin_mail',
            'includeInCustomerMail' => 'yiggle_form_wizard.form.field.include_in_customer_mail',
        ];

        foreach ($checkboxes as $name => $translationKey) {
            $cb = new FieldMetadata($name);
            $cb->setType('checkbox');
            $cb->addOption($this->inlineLabel($this->translator->trans($translationKey, [], 'admin', $locale), $locale));
            $cb->setColSpan(4);
            $typeForm->addItem($cb);
        }
    }

    private function addVatFields(FormMetadata $typeForm, string $locale): void
    {
        $rate = new FieldMetadata('vatRate');
        $rate->setType('single_select');
        $rate->setLabel($this->translator->trans('yiggle_form_wizard.form.field.vat.rate', [], 'admin', $locale), $locale);
        $rate->setColSpan(6);
        $values = new OptionMetadata();
        $values->setName('values');
        $values->setType('collection');
        $percentages = $this->taxRates->current();
        foreach (['', ...array_map(static fn (TaxCategory $category): string => $category->value, TaxCategory::cases())] as $value) {
            if ($value === TaxCategory::SecondReduced->value && ! isset($percentages[$value])) {
                continue;
            }
            $label = $this->translator->trans('yiggle_form_wizard.form.field.vat.' . ($value === '' ? 'none' : $value), [], 'admin', $locale);
            if (isset($percentages[$value])) {
                $label = $this->translator->trans('yiggle_form_wizard.form.field.vat.with_rate', [
                    '%label%' => $label,
                    '%rate%' => $percentages[$value],
                ], 'admin', $locale);
            }
            $option = new OptionMetadata();
            $option->setName($value);
            $option->setTitle($label, $locale);
            $values->addValueOption($option);
        }
        $rate->addOption($values);
        $typeForm->addItem($rate);

        $exclusive = new FieldMetadata('pricesExcludeVat');
        $exclusive->setType('checkbox');
        $exclusive->addOption($this->inlineLabel($this->translator->trans('yiggle_form_wizard.form.field.vat.excludes', [], 'admin', $locale), $locale));
        // `0` is the 0.5 value of `zero`, still stored until the migration of Version20261206120000 has run.
        $exclusive->setDisabledCondition('!vatRate || vatRate == "exempt" || vatRate == "zero" || vatRate == "0"');
        $exclusive->setColSpan(6);
        $typeForm->addItem($exclusive);
    }

    /**
     * @param array<string, string> $sources label translation keys by source key
     */
    private function addOptionSourceField(FormMetadata $typeForm, array $sources, string $locale): void
    {
        $source = new FieldMetadata('optionSource');
        $source->setType('single_select');
        $source->setLabel($this->translator->trans('yiggle_form_wizard.form.field.option_source.label', [], 'admin', $locale), $locale);
        $source->setDescription($this->translator->trans('yiggle_form_wizard.form.field.option_source.info', [], 'admin', $locale), $locale);
        $source->setColSpan(12);
        $values = new OptionMetadata();
        $values->setName('values');
        $values->setType('collection');
        foreach ([
            '' => 'yiggle_form_wizard.form.field.option_source.none',
            ...$sources,
        ] as $value => $labelKey) {
            $option = new OptionMetadata();
            $option->setName((string) $value);
            $option->setTitle($this->translator->trans($labelKey, [], 'admin', $locale), $locale);
            $values->addValueOption($option);
        }
        $source->addOption($values);
        $typeForm->addItem($source);
    }

    /**
     * @param list<FieldRole> $roles
     */
    private function addRoleField(FormMetadata $typeForm, array $roles, string $locale): void
    {
        $role = new FieldMetadata('role');
        $role->setType('single_select');
        $role->setLabel($this->translator->trans('yiggle_form_wizard.form.field.role.label', [], 'admin', $locale), $locale);
        $role->setDescription($this->translator->trans('yiggle_form_wizard.form.field.role.info', [], 'admin', $locale), $locale);
        $role->setColSpan(12);
        $values = new OptionMetadata();
        $values->setName('values');
        $values->setType('collection');
        foreach (['', ...array_map(static fn (FieldRole $role): string => $role->value, $roles)] as $value) {
            $option = new OptionMetadata();
            $option->setName($value);
            $option->setTitle($this->translator->trans('yiggle_form_wizard.form.field.role.' . ($value === '' ? 'none' : $value), [], 'admin', $locale), $locale);
            $values->addValueOption($option);
        }
        $role->addOption($values);
        $typeForm->addItem($role);
    }

    private function addPrefillFields(FormMetadata $typeForm, string $locale, bool $lockable): void
    {
        $param = new FieldMetadata('prefillParam');
        $param->setType('text_line');
        $param->setLabel($this->translator->trans('yiggle_form_wizard.form.field.prefill.param', [], 'admin', $locale), $locale);
        $param->setDescription($this->translator->trans('yiggle_form_wizard.form.field.prefill.param_info', [], 'admin', $locale), $locale);
        $param->setColSpan(6);
        $typeForm->addItem($param);

        if (! $lockable) {
            return;
        }

        $locked = new FieldMetadata('prefillLocked');
        $locked->setType('checkbox');
        $locked->addOption($this->inlineLabel($this->translator->trans('yiggle_form_wizard.form.field.prefill.locked', [], 'admin', $locale), $locale));
        $locked->setDisabledCondition('!prefillParam');
        $locked->setColSpan(6);
        $typeForm->addItem($locked);
    }

    /**
     * @param array{meta?: SuluPropertyMeta, properties?: list<SuluPropertyConfig>} $config
     */
    private function createCustomType(string $key, array $config, string $locale): FormMetadata
    {
        $subType = new FormMetadata();
        $subType->setKey($key);

        $titleKey = $config['meta']['title'] ?? $key;
        $subType->setTitle($this->translator->trans($titleKey, [], 'admin', $locale), $locale);

        foreach (($config['properties'] ?? []) as $subProp) {
            $this->mapPropertyToMetadata($subType, $subProp, $locale);
        }

        return $subType;
    }

    /**
     * @param list<SuluParam> $params
     */
    private function applyParams(FieldMetadata $field, array $params, string $locale): void
    {
        foreach ($params as $param) {
            if ($param['name'] === '') {
                continue;
            }
            $option = new OptionMetadata();
            $option->setName((string) $param['name']);
            $type = (string) ($param['type'] ?? 'string');
            $option->setType($type);
            $value = $param['value'] ?? null;

            if ($type === 'collection') {
                foreach ((array) $value as $row) {
                    if (! isset($row['name'])) {
                        continue;
                    }
                    $vo = new OptionMetadata();
                    $vo->setName((string) $row['name']);
                    if (isset($row['title'])) {
                        $vo->setTitle($this->translator->trans((string) $row['title'], [], 'admin', $locale), $locale);
                    }
                    $option->addValueOption($vo);
                }
            } else {
                $option->setValue(is_scalar($value) ? (string) $value : json_encode($value));
            }
            $field->addOption($option);
        }
    }

    /**
     * A checkbox label next to the box wraps inside its column; a field label above narrow columns overlaps the next one.
     */
    private function inlineLabel(string $label, string $locale): OptionMetadata
    {
        $option = new OptionMetadata();
        $option->setName('label');
        $option->setTitle($label, $locale);

        return $option;
    }

    private function createWidthOptions(string $locale): OptionMetadata
    {
        $values = [
            '12' => '100%',
            '9' => '75%',
            '8' => '66%',
            '6' => '50%',
            '4' => '33%',
            '3' => '25%',
        ];
        $main = new OptionMetadata();
        $main->setName('values');
        $main->setType('collection');
        foreach ($values as $value => $title) {
            $opt = new OptionMetadata();
            $opt->setName($value);
            $opt->setTitle($title, $locale);
            $main->addValueOption($opt);
        }
        return $main;
    }
}
