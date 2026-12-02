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
 * Webhook log tab on a form, guarded by the form permission.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class WebhookAdmin extends Admin
{
    private const string VIEW = FormAdminKeys::EDIT_VIEW . '.webhooks';

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
    ) {
    }

    // After the form and submission admins, so the tab comes after "Submissions".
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

        $navigationItemCollection->get(FormAdminKeys::NAVIGATION_ITEM)
            ->findChildren(new NavigationItem(FormAdminKeys::NAVIGATION_MANAGE))
            ?->addChildView(self::VIEW);
    }

    #[\Override]
    public function configureViews(ViewCollection $viewCollection): void
    {
        if (! $this->securityChecker->hasPermission(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return;
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder(self::VIEW, '/webhook-log')
                ->setResourceKey(WebhookAdminKeys::RESOURCE_KEY_ATTEMPTS)
                ->setListKey(WebhookAdminKeys::LIST_KEY_ATTEMPTS)
                ->setTabTitle('yiggle_form_wizard.webhook.attempts.tab')
                ->setTabOrder(FormAdminKeys::TAB_INTEGRATIONS)
                ->addListAdapters(['table'])
                ->addRouterAttributesToListRequest(['id'])
                ->disableSearching()
                ->disablePagination()
                ->disableColumnOptions()
                ->disableSelection()
                ->setParent(FormAdminKeys::EDIT_VIEW)
        );
    }
}
