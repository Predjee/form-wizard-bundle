<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

/**
 * The current admin user's permissions on the security context of a secured settings section.
 *
 * @internal
 */
interface FormSettingsAccessInterface
{
    public function canView(string $securityContext): bool;

    public function canEdit(string $securityContext): bool;
}
