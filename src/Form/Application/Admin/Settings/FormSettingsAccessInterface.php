<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Settings;

/**
 * @internal
 */
interface FormSettingsAccessInterface
{
    public function canView(string $securityContext): bool;

    public function canEdit(string $securityContext): bool;
}
