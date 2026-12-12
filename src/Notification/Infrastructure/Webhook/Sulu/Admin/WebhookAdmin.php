<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Infrastructure\Webhook\Sulu\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Notification\Application\Webhook\Admin\WebhookAdminKeys;

/**
 * Owns the integrations permission; the webhooks are the *Connections* section of the settings tab.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class WebhookAdmin extends Admin
{
    #[\Override]
    public static function getPriority(): int
    {
        return 20;
    }

    #[\Override]
    public function getSecurityContexts(): array
    {
        return [
            'Sulu' => [
                FormAdminKeys::SECURITY_GROUP => [
                    WebhookAdminKeys::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
                ],
            ],
        ];
    }
}
