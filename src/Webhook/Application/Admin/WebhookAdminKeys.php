<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\Admin;

use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;

/**
 * @internal
 */
final class WebhookAdminKeys
{
    /**
     * The webhooks on the settings tab, their deliveries, test messages and secret rotation (ADR 006, "permissions
     * per task").
     */
    public const string SECURITY_CONTEXT = 'yiggle.dynamic_form_wizard_integrations';

    /**
     * The former *Integrations* tab; its address now forwards to the settings tab.
     */
    public const string INTEGRATIONS_VIEW = FormAdminKeys::EDIT_VIEW . '.integrations';

    /**
     * The former *Webhook log* tab; its address now forwards to the settings tab.
     */
    public const string LEGACY_LOG_VIEW = 'yiggle_form_wizard.webhook_log_redirect';

    private function __construct()
    {
    }
}
