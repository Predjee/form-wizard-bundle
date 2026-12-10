<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Infrastructure\Sulu\Admin;

use Sulu\Bundle\ActivityBundle\Infrastructure\Sulu\Admin\View\ActivityViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivity;
use Yiggle\Hive\Ordering\Application\Admin\OrderingAdminKeys;

/**
 * The shop settings as a menu item under Yiggle Hive, guarded by the shop settings permission. Only registered
 * with commerce enabled.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class OrderingAdmin extends Admin
{
    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly ?ActivityViewBuilderFactoryInterface $activityViewBuilderFactory = null,
    ) {
    }

    // After the form admin, which adds the Yiggle Hive navigation item and the form views.
    #[\Override]
    public static function getPriority(): int
    {
        return 10;
    }

    #[\Override]
    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (! $navigationItemCollection->has(FormAdminKeys::NAVIGATION_ITEM) || ! $this->canForm(PermissionTypes::VIEW) || ! $this->canShopSettings(PermissionTypes::VIEW)) {
            return;
        }

        $shop = new NavigationItem(OrderingAdminKeys::NAVIGATION_SHOP_SETTINGS);
        $shop->setPosition(15);
        $shop->setView(OrderingAdminKeys::SHOP_SETTINGS_VIEW);
        $navigationItemCollection->get(FormAdminKeys::NAVIGATION_ITEM)->addChild($shop);
    }

    #[\Override]
    public function configureViews(ViewCollection $viewCollection): void
    {
        if ($this->canForm(PermissionTypes::VIEW) && $this->canShopSettings(PermissionTypes::VIEW)) {
            $this->configureShopSettings($viewCollection, $this->canShopSettings(PermissionTypes::EDIT));
        }
    }

    #[\Override]
    public function getSecurityContexts(): array
    {
        return [
            'Sulu' => [
                FormAdminKeys::SECURITY_GROUP => [
                    OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
                ],
            ],
        ];
    }

    /**
     * One record without a list: the id is a route default, so the navigation item opens it directly.
     */
    private function configureShopSettings(ViewCollection $viewCollection, bool $canEdit): void
    {
        $viewCollection->add(
            $this->viewBuilderFactory
                ->createResourceTabViewBuilder(OrderingAdminKeys::SHOP_SETTINGS_VIEW, '/shop-settings')
                ->setResourceKey(OrderingAdminKeys::RESOURCE_KEY_SHOP_SETTINGS)
                ->setTitleProperty('')
                ->setAttributeDefault('id', OrderingActivity::SHOP_SETTINGS_ID)
        );
        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(OrderingAdminKeys::SHOP_SETTINGS_VIEW . '.details', '/details', FormAdminKeys::SETTINGS_DOCUMENT_VIEW_TYPE)
                ->setOption('tabTitle', 'yiggle_hive.commerce.shop_settings.title')
                ->setOption('resourceKey', OrderingAdminKeys::RESOURCE_KEY_SHOP_SETTINGS)
                ->setOption('formKey', OrderingAdminKeys::FORM_SHOP_SETTINGS)
                ->setOption('toolbarActions', $canEdit ? [new ToolbarAction('sulu_admin.save')] : [])
                ->setParent(OrderingAdminKeys::SHOP_SETTINGS_VIEW)
        );

        if ($this->activityViewBuilderFactory?->hasActivityListPermission() === true) {
            $viewCollection->add(
                $this->activityViewBuilderFactory
                    ->createActivityListViewBuilder(OrderingAdminKeys::SHOP_SETTINGS_VIEW . '.activity', '/activities', OrderingAdminKeys::RESOURCE_KEY_SHOP_SETTINGS)
                    ->setParent(OrderingAdminKeys::SHOP_SETTINGS_VIEW)
            );
        }
    }

    private function canForm(string $permission): bool
    {
        return $this->securityChecker->hasPermission(FormAdminPermissions::SECURITY_CONTEXT, $permission);
    }

    private function canShopSettings(string $permission): bool
    {
        return $this->securityChecker->hasPermission(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, PermissionTypes::VIEW)
            && $this->securityChecker->hasPermission(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, $permission);
    }
}
