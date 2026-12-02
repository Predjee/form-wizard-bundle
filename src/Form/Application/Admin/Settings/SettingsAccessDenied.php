<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

/**
 * A form save changes values of a settings section the user may not edit.
 *
 * @internal
 */
final class SettingsAccessDenied extends \RuntimeException
{
    public static function forSection(string $sectionKey): self
    {
        return new self(\sprintf('You may not change the settings of section "%s".', $sectionKey));
    }
}
