<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Settings;

/**
 * Label and explanation are translation keys (domain `admin`); the icon is of the admin icon set.
 *
 * @api
 */
final readonly class SettingsChoiceCard
{
    public function __construct(
        public string $label,
        public ?string $help = null,
        public ?string $icon = null,
    ) {
        if ($icon !== null && preg_match('/^[a-zA-Z][a-zA-Z0-9]*$/', $icon) !== 1) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not an icon name.', $icon));
        }
    }
}
