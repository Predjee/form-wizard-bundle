<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Webhook\Admin;

/**
 * @internal
 */
final class WebhookAdminKeys
{
    /**
     * The webhooks on the settings tab, their deliveries, test messages and secret rotation.
     */
    public const string SECURITY_CONTEXT = 'yiggle.hive.integrations';

    private function __construct()
    {
    }
}
