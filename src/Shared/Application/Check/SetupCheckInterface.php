<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Application\Check;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Checks one part of the host setup for `yiggle:form-wizard:check`. Each context contributes its own checks, so a
 * disabled module (such as Commerce) is not checked.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface SetupCheckInterface
{
    public const string TAG = 'yiggle_form_wizard.setup_check';

    /**
     * @return list<CheckResult>
     */
    public function check(): array;
}
