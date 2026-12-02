<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

/**
 * Collects the title, help line and fields of one settings section (ADR 016). Only the bundle turns this into
 * Sulu metadata, so sections do not depend on Sulu's metadata API.
 *
 * @api
 */
final class SettingsSectionBuilder extends SettingsFields
{
    private ?string $title = null;

    private ?string $help = null;

    public function __construct(
        private readonly string $name,
    ) {
    }

    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    /**
     * One line under the title that says what the section is for (ADR 015).
     */
    public function help(string $help): self
    {
        $this->help = $help;

        return $this;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function titleKey(): ?string
    {
        return $this->title;
    }

    public function helpKey(): ?string
    {
        return $this->help;
    }
}
