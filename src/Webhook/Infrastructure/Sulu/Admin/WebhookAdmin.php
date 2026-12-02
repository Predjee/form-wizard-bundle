<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Infrastructure\Sulu\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\WebhookAdminKeys;

/**
 * Integrations tab of a form (ADR 015): webhooks as cards with their deliveries. The address of the former
 * *Webhook log* tab forwards to it.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class WebhookAdmin extends Admin
{
    private const string LEGACY_LOG_PATH = '/forms/:id/webhook-log';

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
    ) {
    }

    // After the form and submission admins, so the tab sorts in after theirs.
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
        $manage?->addChildView(WebhookAdminKeys::INTEGRATIONS_VIEW);
        $manage?->addChildView(WebhookAdminKeys::LEGACY_LOG_VIEW);
    }

    #[\Override]
    public function configureViews(ViewCollection $viewCollection): void
    {
        if (! $this->allows(PermissionTypes::VIEW)) {
            return;
        }

        $actions = [];
        if ($this->allows(PermissionTypes::EDIT)) {
            $actions[] = new ToolbarAction('sulu_admin.save');
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createFormViewBuilder(WebhookAdminKeys::INTEGRATIONS_VIEW, '/integrations')
                ->setResourceKey(FormAdminKeys::RESOURCE_KEY)
                ->setFormKey(FormSettingsTab::formKey(FormSettingsTab::INTEGRATIONS))
                ->setTabTitle('yiggle_form_wizard.webhook.tabs.integrations')
                ->setTabOrder(FormAdminKeys::TAB_INTEGRATIONS)
                ->addToolbarActions($actions)
                ->setParent(FormAdminKeys::EDIT_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(WebhookAdminKeys::LEGACY_LOG_VIEW, self::LEGACY_LOG_PATH, 'yiggle_form_wizard.redirect')
                ->setOption('view', WebhookAdminKeys::INTEGRATIONS_VIEW)
        );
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

    /**
     * Saving the tab writes the whole form, so it needs the form permission as well.
     */
    private function allows(string $permission): bool
    {
        return $this->securityChecker->hasPermission(FormAdminPermissions::SECURITY_CONTEXT, $permission)
            && $this->securityChecker->hasPermission(WebhookAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            && $this->securityChecker->hasPermission(WebhookAdminKeys::SECURITY_CONTEXT, $permission);
    }
}
