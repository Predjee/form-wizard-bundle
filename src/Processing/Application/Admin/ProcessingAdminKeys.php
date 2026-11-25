<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Application\Admin;

/**
 * @internal
 */
final class ProcessingAdminKeys
{
    public const string SECURITY_CONTEXT = 'yiggle.dynamic_form_wizard_processing';

    public const string RESOURCE_KEY_FAILED_MESSAGES = 'fw_failed_messages';

    public const string LIST_KEY_FAILED_MESSAGES = 'fw_failed_messages_list';

    public const string RESOURCE_KEY_UNCONFIRMED = 'fw_unconfirmed_submissions';

    public const string LIST_KEY_UNCONFIRMED = 'fw_unconfirmed_submissions_list';

    public const string VIEW = 'yiggle_form_wizard.processing';

    /**
     * View type registered by the admin JavaScript.
     */
    public const string OVERVIEW_VIEW_TYPE = 'yiggle_form_wizard.processing_overview';
}
