<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Application\Pricing\NoTaxRatePercentages;
use Yiggle\Hive\Form\Application\Pricing\TaxRatePercentagesInterface;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\DisplayOnlyFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\PriceAwareFieldTypeHandlerInterface;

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
     * Price inputs of the *_with_price field types; hidden where forms carry no prices.
     */
    private const array PRICE_PROPERTIES = ['price', 'receiptLabel'];

    private FieldSettingsMetadata $settings;

    public function __construct(
        private FieldTypeRegistryInterface $registry,
        private TranslatorInterface $translator,
        private ConditionFieldMetadataFactory $conditionFields,
        private FormPaymentProfileInterface $payments,
        TaxRatePercentagesInterface $taxRates = new NoTaxRatePercentages(),
        private OptionSourceRegistry $optionSources = new OptionSourceRegistry(),
    ) {
        $this->settings = new FieldSettingsMetadata($translator, $taxRates);
    }

    public function createFromHandler(string $key, FieldTypeHandlerInterface $handler, string $locale, bool $prefillable = true): FormMetadata
    {
        $fieldType = new FormMetadata();
        $fieldType->setKey($key);

        $fieldType->setTitle(
            $this->translator->trans('yiggle_hive.form.field.type.' . $key, [], 'admin', $locale),
            $locale
        );

        $this->settings->addCommon($fieldType, $locale, ! $handler instanceof DisplayOnlyFieldTypeInterface);

        // Row fields are stored inside their group, not as fields of their own, so only a form's fields take sources.
        $sources = $prefillable && $key === CoreFieldType::CHOICE_WITH_PRICE ? $this->optionSources->labels() : [];
        foreach ($handler->getSuluProperties() as $propertyConfig) {
            if ($sources !== [] && ($propertyConfig['name'] ?? null) === 'options') {
                $this->settings->addOptionSource($fieldType, $sources, $locale);
                $propertyConfig['disabledCondition'] = 'optionSource != null && optionSource != ""';
            }
            $this->mapPropertyToMetadata($fieldType, $propertyConfig, $locale);
        }

        if ($handler instanceof PriceAwareFieldTypeHandlerInterface && $this->payments->offersPrices()) {
            $this->settings->addVat($fieldType, $locale);
        }

        $roles = array_values(array_filter(
            FieldRole::forType($key),
            fn (FieldRole $role): bool => ! $role->isForPayments() || $this->payments->offersPayments(),
        ));
        if ($prefillable && $roles !== []) {
            $this->settings->addRole($fieldType, $roles, $locale);
        }

        if ($prefillable && $handler instanceof PrefillableFieldTypeInterface) {
            $this->settings->addPrefill($fieldType, $locale, $key !== CoreFieldType::HIDDEN);
        }

        return $fieldType;
    }

    /**
     * @param SuluPropertyConfig $config
     */
    public function mapPropertyToMetadata(FormMetadata $parent, array $config, string $locale): void
    {
        $name = $config['name'] ?? null;
        if (! $name || (! $this->payments->offersPrices() && \in_array($name, self::PRICE_PROPERTIES, true))) {
            return;
        }

        $field = new FieldMetadata((string) $name);
        $field->setType($config['type'] ?? 'text_line');
        $field->setColSpan((int) ($config['colspan'] ?? 12));

        $labelKey = $config['meta']['title'] ?? ('yiggle_hive.form.field.' . $name);
        $label = $this->translator->trans($labelKey, [], 'admin', $locale);
        if ($field->getType() === 'checkbox') {
            $field->addOption(FieldSettingsMetadata::inlineLabel($label, $locale));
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
}
