<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsField;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsFieldOption;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;

/**
 * The only place that turns settings sections and admin forms into Sulu form metadata (ADR 016).
 *
 * @internal
 */
final readonly class SettingsMetadataFactory
{
    public const string TOGGLE_TYPE = 'fw_section_toggle';

    private const string DOMAIN = 'admin';

    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Fields of the section are disabled for users who may not change it (see FormSettingsSections::readOnly()) and
     * the section is hidden from users who may not see it (FormSettingsSections::hidden()); the metadata itself
     * stays the same for everyone, because Sulu caches it.
     */
    public function section(SettingsSectionBuilder $builder, string $sectionKey, string $locale): SectionMetadata
    {
        $section = $this->plainSection($builder, $locale, $sectionKey);
        $section->setVisibleCondition(self::visibleFor($sectionKey));

        return $section;
    }

    /**
     * A collapsed section (ADR 017): a toggle showing the section's summary comes first, the other fields only show
     * while it is open. The toggle is never disabled, so who may only read the section can still open it.
     *
     * @param list<string> $payloadKeys the section's payload keys; a rejected save naming one opens the section
     */
    public function collapsedSection(SettingsSectionBuilder $builder, string $sectionKey, array $payloadKeys, string $locale): SectionMetadata
    {
        $toggleName = FormSettingsSections::toggleName($sectionKey);
        $toggle = new SettingsField($toggleName, self::TOGGLE_TYPE);
        $toggle->param('section', $sectionKey)->paramList('fields', array_combine($payloadKeys, $payloadKeys));

        $section = $this->plainSection($builder, $locale, $sectionKey, $this->field($toggle, $locale));
        $section->setVisibleCondition(self::visibleFor($sectionKey));
        $open = \sprintf('%s == true', $toggleName);
        foreach ($section->getItems() as $name => $item) {
            if ($name !== $toggleName && $item instanceof FieldMetadata) {
                $own = $item->getVisibleCondition();
                $item->setVisibleCondition($own === null ? $open : \sprintf('%s && (%s)', $open, $own));
            }
        }

        return $section;
    }

    /**
     * Without schema; the loader adds it, because only Sulu's schema provider knows the field types.
     */
    public function form(AdminFormBuilder $builder, string $key, string $locale): FormMetadata
    {
        $form = new FormMetadata();
        $form->setKey($key);
        foreach ($builder->items() as $item) {
            $form->addItem(match (true) {
                ! $item instanceof SettingsSectionBuilder => $this->field($item, $locale),
                $item->isCollapsed() => $this->collapsedSection($item, $item->name(), array_map(static fn (SettingsField $field): string => $field->name(), $item->fields()), $locale),
                default => $this->plainSection($item, $locale),
            });
        }

        return $form;
    }

    public static function disabledFor(string $readOnlyKey, ?string $condition = null): string
    {
        $readOnly = \sprintf('(%1$s && %2$s in %1$s)', FormSettingsSections::READ_ONLY_KEY, json_encode($readOnlyKey, \JSON_THROW_ON_ERROR));

        return $condition === null ? $readOnly : \sprintf('(%s) || %s', $condition, $readOnly);
    }

    public static function visibleFor(string $sectionKey): string
    {
        return \sprintf('!(%1$s && %2$s in %1$s)', FormSettingsSections::HIDDEN_KEY, json_encode($sectionKey, \JSON_THROW_ON_ERROR));
    }

    private function plainSection(SettingsSectionBuilder $builder, string $locale, ?string $readOnlyKey = null, ?FieldMetadata $first = null): SectionMetadata
    {
        $section = new SectionMetadata($builder->name());
        if ($first !== null) {
            $section->addItem($first);
        }
        $section->setColSpan($builder->width());
        if ($builder->titleKey() !== null) {
            $section->setLabel($this->trans($builder->titleKey(), $locale), $locale);
        }
        if ($builder->helpKey() !== null) {
            $section->setDescription($this->trans($builder->helpKey(), $locale), $locale);
        }
        foreach ($builder->fields() as $field) {
            $metadata = $this->field($field, $locale);
            if ($readOnlyKey !== null) {
                $metadata->setDisabledCondition(self::disabledFor($readOnlyKey, $field->disabledCondition()));
            }
            $section->addItem($metadata);
        }

        return $section;
    }

    private function field(SettingsField $field, string $locale): FieldMetadata
    {
        $metadata = new FieldMetadata($field->name());
        $metadata->setType($field->type());
        $metadata->setColSpan($field->width());
        $metadata->setRequired($field->isRequired());
        $metadata->setVisibleCondition($field->visibleCondition());
        $metadata->setDisabledCondition($field->disabledCondition());
        $metadata->setDefaultType($field->defaultType());
        if ($field->label() !== null) {
            $metadata->setLabel($this->trans($field->label(), $locale), $locale);
        }
        if ($field->helpText() !== null) {
            $metadata->setDescription($this->trans($field->helpText(), $locale), $locale);
        }

        foreach ($field->options() as $option) {
            $metadata->addOption($this->option($option, $locale));
        }

        foreach ($field->blockTypes() as $blockType) {
            $type = new FormMetadata();
            $type->setKey($blockType->name());
            if ($blockType->title() !== null) {
                $type->setTitle($this->trans($blockType->title(), $locale), $locale);
            }
            foreach ($blockType->fields() as $child) {
                $type->addItem($this->field($child, $locale));
            }
            $metadata->addType($type);
        }

        return $metadata;
    }

    private function option(SettingsFieldOption $option, string $locale): OptionMetadata
    {
        $metadata = new OptionMetadata();
        $metadata->setName($option->name);
        $metadata->setType($option->type);

        if ($option->type !== SettingsFieldOption::COLLECTION) {
            $metadata->setValue($option->value);

            return $metadata;
        }

        foreach ($option->entries as $entry) {
            $value = new OptionMetadata();
            $value->setName($entry['name']);
            $value->setValue($entry['value']);
            if ($entry['title'] !== null) {
                $value->setTitle($this->trans($entry['title'], $locale), $locale);
            }
            $metadata->addValueOption($value);
        }

        return $metadata;
    }

    private function trans(string $key, string $locale): string
    {
        return $this->translator->trans($key, [], self::DOMAIN, $locale);
    }
}
