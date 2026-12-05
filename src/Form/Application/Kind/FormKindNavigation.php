<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Kind;

/**
 * The admin menu item of a form kind. `label` is a translation key (domain `admin`), `icon` a Sulu icon such as
 * `su-shop` and `position` its place among Sulu's top-level items.
 *
 * @api
 */
final readonly class FormKindNavigation
{
    public function __construct(
        public string $label,
        public string $icon = 'su-list-check',
        public int $position = 36,
    ) {
    }
}
