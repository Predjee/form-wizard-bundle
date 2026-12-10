<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Webhook\Admin;

use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;

/**
 * @internal
 */
final class WebhookAdminKeys
{
    /**
     * The webhooks on the settings tab, their deliveries, test messages and secret rotation.
     */
    public const string SECURITY_CONTEXT = 'yiggle.hive.integrations';

    /**
     * The former *Integrations* tab; its address now forwards to the settings tab.
     */
    public const string INTEGRATIONS_VIEW = FormAdminKeys::EDIT_VIEW . '.integrations';

    /**
     * The former *Webhook log* tab; its address now forwards to the settings tab.
     */
    public const string LEGACY_LOG_VIEW = 'yiggle_hive.webhook_log_redirect';

    private function __construct()
    {
    }
}
