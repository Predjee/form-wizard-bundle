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

    /**
     * An export moves personal data out of the admin in bulk, so viewing submissions does not imply it (ADR 006).
     */
    public const string EXPORT_SECURITY_CONTEXT = 'yiggle.dynamic_form_wizard_submissions_export';

    public const string RESOURCE_KEY = 'fw_submissions';

    public const string LIST_KEY = 'fw_submissions_list';

    private function __construct()
    {
    }
}
