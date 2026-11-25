<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

/**
 * Sulu security context and resource keys of the submissions views in the admin.
 *
 * @internal
 */
final class SubmissionAdminKeys
{
    public const string SECURITY_CONTEXT = 'yiggle.dynamic_form_wizard_submissions';

    public const string RESOURCE_KEY = 'fw_submissions';

    public const string LIST_KEY = 'fw_submissions_list';

    private function __construct()
    {
    }
}
