<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

/**
 * The fields of one block type of a blocks field.
 *
 * @api
 */
final class SettingsBlockType extends SettingsFields
{
    public function __construct(
        private readonly string $name,
        private readonly ?string $title = null,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function title(): ?string
    {
        return $this->title;
    }
}
