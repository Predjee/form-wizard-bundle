<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Application\Check;

/**
 * Container parameters holding framework configuration the setup checks need but the compiled container does not
 * expose; filled in by a compiler pass.
 *
 * @internal
 */
final class SetupCheckParameters
{
    public const string MESSENGER_ROUTING = 'yiggle_form_wizard.check.messenger_routing';

    public const string MAILER_DSNS = 'yiggle_form_wizard.check.mailer_dsns';

    private function __construct()
    {
    }
}
