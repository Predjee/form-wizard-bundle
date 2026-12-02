<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

/**
 * A settings section guarded by its own Sulu security context on top of the form permissions (ADR 006, "permissions
 * per task"). Without view its values are left out of the form resource; without edit a form save that changes them
 * is refused.
 *
 * @api
 */
interface SecuredFormSettingsSectionInterface extends FormSettingsSectionInterface
{
    public function securityContext(): string;
}
