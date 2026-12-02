<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\Admin;

use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;

/**
 * @internal
 */
final class WebhookAdminKeys
{
    public const string INTEGRATIONS_VIEW = FormAdminKeys::EDIT_VIEW . '.integrations';

    /**
     * The former *Webhook log* tab; its address now forwards to the integrations tab.
     */
    public const string LEGACY_LOG_VIEW = 'yiggle_form_wizard.webhook_log_redirect';

    private function __construct()
    {
    }
}
