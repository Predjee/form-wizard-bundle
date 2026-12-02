<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Infrastructure\Sulu\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\WebhookAdminKeys;

/**
 * Owns the integrations permission; the webhooks are the *Connections* section of the settings tab (FW-953). The
 * addresses of the former *Integrations* and *Webhook log* tabs forward to it.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class WebhookAdmin extends Admin
{
    /**
     * @var array<string, string> view name => path
     */
    private const array LEGACY_VIEWS = [
        WebhookAdminKeys::INTEGRATIONS_VIEW => '/forms/:id/integrations',
        WebhookAdminKeys::LEGACY_LOG_VIEW => '/forms/:id/webhook-log',
    ];

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
    ) {
    }

    #[\Override]
    public static function getPriority(): int
    {
        return 20;
    }

    #[\Override]
    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (! $navigationItemCollection->has(FormAdminKeys::NAVIGATION_ITEM)) {
            return;
        }

        $manage = $navigationItemCollection->get(FormAdminKeys::NAVIGATION_ITEM)
            ->findChildren(new NavigationItem(FormAdminKeys::NAVIGATION_MANAGE));
        foreach (array_keys(self::LEGACY_VIEWS) as $view) {
            $manage?->addChildView($view);
        }
    }

    #[\Override]
    public function configureViews(ViewCollection $viewCollection): void
    {
        if (! $this->securityChecker->hasPermission(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return;
        }

        foreach (self::LEGACY_VIEWS as $view => $path) {
            $viewCollection->add(
                $this->viewBuilderFactory
                    ->createViewBuilder($view, $path, 'yiggle_form_wizard.redirect')
                    ->setOption('view', FormAdminKeys::SETTINGS_VIEW)
            );
        }
    }

    #[\Override]
    public function getSecurityContexts(): array
    {
        return [
            'Sulu' => [
                'Form Wizard' => [
                    WebhookAdminKeys::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
                ],
            ],
        ];
    }
}
