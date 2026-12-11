<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Settings;

/**
 * One choice drawn as a card: its label, a one-line explanation (translation keys, domain `admin`) and an icon of
 * the admin icon set.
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
