<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Settings;

/**
 * Without view its values are left out of the form resource; without edit a save that changes them is refused.
 *
 * @api
 */
interface SecuredFormSettingsSectionInterface extends FormSettingsSectionInterface
{
    public function securityContext(): string;
}
