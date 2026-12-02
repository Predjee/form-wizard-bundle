<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

/**
 * The field kinds of the settings screens. Labels are translation keys (domain `admin`).
 *
 * @api
 */
abstract class SettingsFields
{
    /**
     * @var array<string, SettingsField>
     */
    private array $fields = [];

    public function text(string $name, string $label): SettingsField
    {
        return $this->field($name, 'text_line', $label);
    }

    public function textArea(string $name, string $label): SettingsField
    {
        return $this->field($name, 'text_area', $label);
    }

    public function richText(string $name, string $label): SettingsField
    {
        return $this->field($name, 'text_editor', $label);
    }

    public function number(string $name, string $label): SettingsField
    {
        return $this->field($name, 'number', $label);
    }

    public function email(string $name, string $label): SettingsField
    {
        return $this->field($name, 'email', $label);
    }

    public function url(string $name, string $label): SettingsField
    {
        return $this->field($name, 'url', $label);
    }

    /**
     * A page, media or external link (Sulu's link field).
     */
    public function link(string $name, string $label): SettingsField
    {
        return $this->field($name, 'link', $label);
    }

    public function dateTime(string $name, string $label): SettingsField
    {
        return $this->field($name, 'datetime', $label);
    }

    public function color(string $name, string $label): SettingsField
    {
        return $this->field($name, 'color', $label);
    }

    public function image(string $name, string $label): SettingsField
    {
        return $this->field($name, 'single_media_selection', $label)->param('types', 'image');
    }

    /**
     * An on/off toggle, for a switch that shows or hides the fields that depend on it (ADR 015).
     */
    public function switch(string $name, string $label): SettingsField
    {
        return $this->field($name, 'checkbox', $label)->param('type', 'toggler');
    }

    public function checkbox(string $name, string $label): SettingsField
    {
        return $this->field($name, 'checkbox', $label);
    }

    public function singleSelect(string $name, string $label): SettingsField
    {
        return $this->field($name, 'single_select', $label);
    }

    public function select(string $name, string $label): SettingsField
    {
        return $this->field($name, 'select', $label);
    }

    /**
     * A list of blocks; add its types with SettingsField::blockType().
     */
    public function blocks(string $name, string $label): SettingsField
    {
        return $this->field($name, 'block', $label);
    }

    /**
     * Any other Sulu field type, including the bundle's own admin field types.
     */
    public function field(string $name, string $type, ?string $label = null): SettingsField
    {
        if (isset($this->fields[$name])) {
            throw new \LogicException(\sprintf('The field "%s" is added twice.', $name));
        }

        return $this->fields[$name] = new SettingsField($name, $type, $label);
    }

    /**
     * @return list<SettingsField>
     */
    public function fields(): array
    {
        return array_values($this->fields);
    }
}
