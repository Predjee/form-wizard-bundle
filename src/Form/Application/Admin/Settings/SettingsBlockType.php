<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Settings;

/**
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
