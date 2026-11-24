<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Service\CommerceFeature;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\DisplayOnlyFieldTypeInterface;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\PrefillableFieldTypeInterface;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\PriceAwareFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\WizardFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\Handler\HiddenFieldTypeHandler;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\WizardFieldTypeRegistry;
use Yiggle\FormWizardBundle\Support\PHPStan\Types;

/**
 * @phpstan-import-type SuluPropertyConfig from Types
 * @phpstan-import-type SuluParam from Types
 * @phpstan-import-type SuluPropertyMeta from Types
 */
final readonly class FieldMetadataFactory
{
    /**
     * Price inputs of the *_with_price field types; hidden when commerce is disabled.
     */
    private const array PRICE_PROPERTIES = ['price', 'receiptLabel'];

    public function __construct(
        private WizardFieldTypeRegistry $registry,
        private TranslatorInterface $translator,
        private ConditionFieldMetadataFactory $conditionFields,
        private CommerceFeature $commerce,
    ) {
    }

    public function createFromHandler(WizardFieldTypeHandlerInterface $handler, string $locale, bool $prefillable = true): FormMetadata
    {
        $key = $handler->getKey();
        $fieldType = new FormMetadata();
        $fieldType->setKey($key);

        $fieldType->setTitle(
            $this->translator->trans('yiggle_form_wizard.admin.field.type.' . $key, [], 'admin', $locale),
            $locale
        );

        $this->addCommonFields($fieldType, $locale, ! $handler instanceof DisplayOnlyFieldTypeInterface);

        foreach ($handler->getSuluProperties() as $propertyConfig) {
            $this->mapPropertyToMetadata($fieldType, $propertyConfig, $locale);
        }

        if ($handler instanceof PriceAwareFieldTypeHandlerInterface && $this->commerce->isEnabled()) {
            $this->addVatFields($fieldType, $locale);
        }

        if ($prefillable && $handler instanceof PrefillableFieldTypeInterface) {
            $this->addPrefillFields($fieldType, $locale, $key !== HiddenFieldTypeHandler::KEY);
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

        $labelKey = $config['meta']['title'] ?? ('yiggle_form_wizard.admin.field.' . $name);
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
                    $type = $this->createFromHandler($this->registry->get((string) $typeName), $locale, $name !== 'rowFields');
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
        $width->setLabel($this->translator->trans('yiggle_form_wizard.admin.field.width', [], 'admin', $locale), $locale);
        $width->setColSpan(12);
        $width->addOption($this->createWidthOptions($locale));
        $typeForm->addItem($width);

        $nameField = new FieldMetadata('name');
        $nameField->setType('text_line');
        $nameField->setLabel($this->translator->trans('yiggle_form_wizard.admin.field.name', [], 'admin', $locale), $locale);
        $nameField->setRequired(true);
        $nameField->setColSpan(6);
        $typeForm->addItem($nameField);

        $labelField = new FieldMetadata('label');
        $labelField->setType('text_line');
        $labelField->setLabel($this->translator->trans('yiggle_form_wizard.admin.field.label', [], 'admin', $locale), $locale);
        $labelField->setRequired(true);
        $labelField->setColSpan(6);
        $typeForm->addItem($labelField);

        if (! $takesInput) {
            return;
        }

        $checkboxes = [
            'required' => 'yiggle_form_wizard.admin.field.required',
            'includeInAdminMail' => 'yiggle_form_wizard.admin.field.include_in_admin_mail',
            'includeInCustomerMail' => 'yiggle_form_wizard.admin.field.include_in_customer_mail',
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
        $rate->setLabel($this->translator->trans('yiggle_form_wizard.admin.field.vat.rate', [], 'admin', $locale), $locale);
        $rate->setColSpan(6);
        $values = new OptionMetadata();
        $values->setName('values');
        $values->setType('collection');
        foreach ([
            '' => 'none',
            '21' => 'standard',
            '9' => 'reduced',
            '0' => 'zero',
            'exempt' => 'exempt',
        ] as $value => $key) {
            $option = new OptionMetadata();
            $option->setName((string) $value);
            $option->setTitle($this->translator->trans('yiggle_form_wizard.admin.field.vat.' . $key, [], 'admin', $locale), $locale);
            $values->addValueOption($option);
        }
        $rate->addOption($values);
        $typeForm->addItem($rate);

        $exclusive = new FieldMetadata('pricesExcludeVat');
        $exclusive->setType('checkbox');
        $exclusive->addOption($this->inlineLabel($this->translator->trans('yiggle_form_wizard.admin.field.vat.excludes', [], 'admin', $locale), $locale));
        $exclusive->setDisabledCondition('!vatRate || vatRate == "exempt" || vatRate == "0"');
        $exclusive->setColSpan(6);
        $typeForm->addItem($exclusive);
    }

    private function addPrefillFields(FormMetadata $typeForm, string $locale, bool $lockable): void
    {
        $param = new FieldMetadata('prefillParam');
        $param->setType('text_line');
        $param->setLabel($this->translator->trans('yiggle_form_wizard.admin.field.prefill.param', [], 'admin', $locale), $locale);
        $param->setDescription($this->translator->trans('yiggle_form_wizard.admin.field.prefill.param_info', [], 'admin', $locale), $locale);
        $param->setColSpan(6);
        $typeForm->addItem($param);

        if (! $lockable) {
            return;
        }

        $locked = new FieldMetadata('prefillLocked');
        $locked->setType('checkbox');
        $locked->addOption($this->inlineLabel($this->translator->trans('yiggle_form_wizard.admin.field.prefill.locked', [], 'admin', $locale), $locale));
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
