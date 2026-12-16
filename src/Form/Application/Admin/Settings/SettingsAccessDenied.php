<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Settings;

/**
 * @internal
 */
final class SettingsAccessDenied extends \RuntimeException
{
    public static function forSection(string $sectionKey): self
    {
        return new self(\sprintf('You may not change the settings of section "%s".', $sectionKey));
    }
}
