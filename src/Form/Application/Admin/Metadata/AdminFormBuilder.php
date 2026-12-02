<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Metadata;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsField;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsFields;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;

/**
 * Collects the fields and sections of one admin form, in the order they are added (ADR 016). Uses the field kinds
 * of the settings sections; only the bundle turns it into Sulu metadata.
 *
 * @api
 */
final class AdminFormBuilder extends SettingsFields
{
    /**
     * @var list<SettingsField|SettingsSectionBuilder>
     */
    private array $items = [];

    /**
     * @var array<string, true>
     */
    private array $sectionNames = [];

    #[\Override]
    public function field(string $name, string $type, ?string $label = null): SettingsField
    {
        if (isset($this->sectionNames[$name])) {
            throw new \LogicException(\sprintf('The name "%s" is used by a section already.', $name));
        }

        return $this->items[] = parent::field($name, $type, $label);
    }

    public function section(string $name): SettingsSectionBuilder
    {
        if (isset($this->sectionNames[$name]) || \in_array($name, array_map(static fn (SettingsField $field): string => $field->name(), $this->fields()), true)) {
            throw new \LogicException(\sprintf('The name "%s" is added twice.', $name));
        }
        $this->sectionNames[$name] = true;

        return $this->items[] = new SettingsSectionBuilder($name);
    }

    /**
     * @return list<SettingsField|SettingsSectionBuilder>
     */
    public function items(): array
    {
        return $this->items;
    }
}
