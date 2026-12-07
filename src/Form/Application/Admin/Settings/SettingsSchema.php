<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Settings;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormInterface;

/**
 * The sections and fields of a settings screen as JSON for the admin's own settings document (ADR 024), built from
 * the same definitions as Sulu's form metadata. A screen is a Sulu form key: a form tab (`hive_form_settings`) or an
 * AdminFormInterface form (`hive_shop_settings_details`).
 *
 * @phpstan-type Field array{name: string, type: string, label: string|null, help: string|null, width: int, required: bool, visibleCondition: string|null, disabledCondition: string|null, defaultType: string|null, options: array<string, mixed>, blockTypes: list<array{name: string, title: string|null, fields: list<array<string, mixed>>}>}
 * @phpstan-type Section array{key: string|null, name: string|null, title: string|null, help: string|null, width: int, technical: bool, fields: list<Field>}
 *
 * @internal
 */
final readonly class SettingsSchema
{
    private const string DOMAIN = 'admin';

    /**
     * @param ServiceLocator<AdminFormInterface> $forms
     */
    public function __construct(
        private FormSettingsSections $sections,
        #[AutowireLocator(AdminFormInterface::TAG, defaultIndexMethod: 'key')]
        private ServiceLocator $forms,
        private TranslatorInterface $translator,
        // Sulu's own, so choices from a service are read exactly as Sulu's form metadata reads them.
        #[Autowire(service: 'sulu_admin.expression_language')]
        private ExpressionLanguage $expressions,
    ) {
    }

    /**
     * @return array{screen: string, sections: list<Section>}|null null for an unknown screen
     */
    public function of(string $screen, string $locale): ?array
    {
        $tab = FormSettingsTab::fromFormKey($screen);
        if ($tab !== null) {
            $sections = $this->sections->forTab($tab);

            return $sections === [] ? null : [
                'screen' => $screen,
                'sections' => $this->tabSections($sections, $locale),
            ];
        }

        if (! $this->forms->has($screen)) {
            return null;
        }

        $builder = new AdminFormBuilder();
        $this->forms->get($screen)->build($builder);

        return [
            'screen' => $screen,
            'sections' => $this->formSections($builder, $locale),
        ];
    }

    /**
     * @param list<FormSettingsSectionInterface> $sections
     *
     * @return list<Section>
     */
    private function tabSections(array $sections, string $locale): array
    {
        $hidden = $this->sections->hidden();
        $result = [];
        foreach ($sections as $section) {
            if (\in_array($section::key(), $hidden, true)) {
                continue;
            }
            $builder = new SettingsSectionBuilder(FormSettingsSections::sectionName($section));
            $section->build($builder);
            $result[] = $this->section($builder, $section::key(), $locale);
        }

        return $result;
    }

    /**
     * Fields outside any section are grouped in an untitled section, in their place.
     *
     * @return list<Section>
     */
    private function formSections(AdminFormBuilder $builder, string $locale): array
    {
        $result = [];
        $loose = [];
        foreach ($builder->items() as $item) {
            if ($item instanceof SettingsField) {
                $loose[] = $this->field($item, $locale);

                continue;
            }
            if ($loose !== []) {
                $result[] = self::untitled($loose);
                $loose = [];
            }
            $result[] = $this->section($item, $item->name(), $locale);
        }
        if ($loose !== []) {
            $result[] = self::untitled($loose);
        }

        return $result;
    }

    /**
     * @return Section
     */
    private function section(SettingsSectionBuilder $builder, string $key, string $locale): array
    {
        return [
            'key' => $key,
            'name' => $builder->name(),
            'title' => $this->trans($builder->titleKey(), $locale),
            'help' => $this->trans($builder->helpKey(), $locale),
            'width' => $builder->width(),
            'technical' => $builder->isTechnical(),
            'fields' => array_map(fn (SettingsField $field): array => $this->field($field, $locale), $builder->fields()),
        ];
    }

    /**
     * @param list<Field> $fields
     *
     * @return Section
     */
    private static function untitled(array $fields): array
    {
        return [
            'key' => null,
            'name' => null,
            'title' => null,
            'help' => null,
            'width' => 12,
            'technical' => false,
            'fields' => $fields,
        ];
    }

    /**
     * @return Field
     */
    private function field(SettingsField $field, string $locale): array
    {
        $options = [];
        foreach ($field->options() as $option) {
            $options[$option->name] = $this->option($option, $locale);
        }

        return [
            'name' => $field->name(),
            'type' => $field->type(),
            'label' => $this->trans($field->label(), $locale),
            'help' => $this->trans($field->helpText(), $locale),
            'width' => $field->width(),
            'required' => $field->isRequired(),
            'visibleCondition' => $field->visibleCondition(),
            'disabledCondition' => $field->disabledCondition(),
            'defaultType' => $field->defaultType(),
            'options' => $options,
            'blockTypes' => array_map(fn (SettingsBlockType $type): array => [
                'name' => $type->name(),
                'title' => $this->trans($type->title(), $locale),
                'fields' => array_map(fn (SettingsField $child): array => $this->field($child, $locale), $type->fields()),
            ], $field->blockTypes()),
        ];
    }

    private function option(SettingsFieldOption $option, string $locale): mixed
    {
        return match ($option->type) {
            SettingsFieldOption::EXPRESSION => $this->expressions->evaluate((string) $option->value, [
                'locale' => $locale,
            ]),
            SettingsFieldOption::COLLECTION => array_map(fn (array $entry): array => [
                'name' => $entry['name'],
                'value' => $entry['value'],
                'title' => $this->trans($entry['title'], $locale),
            ], $option->entries),
            default => $option->value,
        };
    }

    private function trans(?string $key, string $locale): ?string
    {
        return $key === null ? null : $this->translator->trans($key, [], self::DOMAIN, $locale);
    }
}
