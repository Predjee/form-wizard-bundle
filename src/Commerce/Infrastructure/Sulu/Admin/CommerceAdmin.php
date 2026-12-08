<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Sulu\Admin;

use Sulu\Bundle\ActivityBundle\Infrastructure\Sulu\Admin\View\ActivityViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Commerce\Application\Admin\CommerceActivity;
use Yiggle\Hive\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;

/**
 * The discount codes and the shop settings as menu items under Yiggle Hive and the payment tab of a form, guarded by
 * the payment permission (ADR 006, "permissions per task"). Only registered with commerce enabled.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class CommerceAdmin extends Admin
{
    /**
     * Sulu's table with an empty state that says what to add (assets/admin/shared/EmptyStateTableAdapter.js).
     */
    private const string LIST_ADAPTER = 'hive_table';

    private const array DISCOUNT_DETAIL_VIEWS = [
        CommerceAdminKeys::DISCOUNT_KIND_VIEW,
        CommerceAdminKeys::DISCOUNT_OPEN_VIEW,
        CommerceAdminKeys::DISCOUNT_ADD_VIEW,
        CommerceAdminKeys::DISCOUNT_ADD_VIEW . '.details',
        CommerceAdminKeys::DISCOUNT_EDIT_VIEW,
        CommerceAdminKeys::DISCOUNT_EDIT_VIEW . '.details',
        CommerceAdminKeys::SERIES_ADD_VIEW,
        CommerceAdminKeys::SERIES_ADD_VIEW . '.details',
        CommerceAdminKeys::SERIES_EDIT_VIEW,
        CommerceAdminKeys::SERIES_EDIT_VIEW . '.details',
        CommerceAdminKeys::SERIES_EDIT_VIEW . '.codes',
        CommerceAdminKeys::SERIES_CODE_EDIT_VIEW,
        CommerceAdminKeys::SERIES_CODE_EDIT_VIEW . '.details',
    ];

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly ?ActivityViewBuilderFactoryInterface $activityViewBuilderFactory = null,
    ) {
    }

    // After the form admin, so the payment tab comes after the tabs of the form.
    #[\Override]
    public static function getPriority(): int
    {
        return 10;
    }

    // Codes apply across forms, so they get their own item between *Forms* and *Shop settings*. The detail views of
    // codes and series do not share the list's path prefix, hence the child views.
    #[\Override]
    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (! $navigationItemCollection->has(FormAdminKeys::NAVIGATION_ITEM)) {
            return;
        }
        $parent = $navigationItemCollection->get(FormAdminKeys::NAVIGATION_ITEM);

        $parent->findChildren(new NavigationItem(FormAdminKeys::NAVIGATION_MANAGE))
            ?->addChildView(CommerceAdminKeys::PAYMENT_VIEW);

        if ($this->canForm(PermissionTypes::VIEW) && $this->canPayment(PermissionTypes::VIEW)) {
            $codes = new NavigationItem(CommerceAdminKeys::NAVIGATION_DISCOUNT_CODES);
            $codes->setPosition(12);
            $codes->setView(CommerceAdminKeys::DISCOUNT_LIST_VIEW);
            $codes->setChildViews(self::DISCOUNT_DETAIL_VIEWS);
            $parent->addChild($codes);
        }

        if ($this->canForm(PermissionTypes::VIEW) && $this->canShopSettings(PermissionTypes::VIEW)) {
            $shop = new NavigationItem(CommerceAdminKeys::NAVIGATION_SHOP_SETTINGS);
            $shop->setPosition(15);
            $shop->setView(CommerceAdminKeys::SHOP_SETTINGS_VIEW);
            $parent->addChild($shop);
        }
    }

    #[\Override]
    public function configureViews(ViewCollection $viewCollection): void
    {
        if ($this->canForm(PermissionTypes::VIEW) && $this->canShopSettings(PermissionTypes::VIEW)) {
            $this->configureShopSettings($viewCollection, $this->canShopSettings(PermissionTypes::EDIT));
        }
        if (! $this->canForm(PermissionTypes::VIEW) || ! $this->canPayment(PermissionTypes::VIEW)) {
            return;
        }

        $canEdit = $this->canPayment(PermissionTypes::EDIT);

        $listActions = [];
        if ($canEdit) {
            $listActions[] = new ToolbarAction('sulu_admin.add');
            $listActions[] = new ToolbarAction('sulu_admin.delete');
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder(CommerceAdminKeys::DISCOUNT_LIST_VIEW, '/discount-codes')
                ->setResourceKey(CommerceAdminKeys::RESOURCE_KEY_DISCOUNTS)
                ->setListKey(CommerceAdminKeys::LIST_KEY_DISCOUNTS)
                ->setTitle('yiggle_hive.commerce.discount_codes.title')
                ->addListAdapters([self::LIST_ADAPTER])
                ->addAdapterOptions([
                    self::LIST_ADAPTER => self::emptyState('yiggle_hive.commerce.discount_codes.', $canEdit),
                ])
                ->addToolbarActions($listActions)
                ->setAddView(CommerceAdminKeys::DISCOUNT_KIND_VIEW)
                ->setEditView(CommerceAdminKeys::DISCOUNT_OPEN_VIEW)
                ->disableColumnOptions()
        );
        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(CommerceAdminKeys::LEGACY_DISCOUNT_LIST_VIEW, '/form-wizard/discount-codes', 'yiggle_hive.redirect')
                ->setOption('view', CommerceAdminKeys::DISCOUNT_LIST_VIEW)
        );
        $this->configureListRouting($viewCollection);

        foreach ([
            CommerceAdminKeys::DISCOUNT_ADD_VIEW => '/discount-codes/add',
            CommerceAdminKeys::DISCOUNT_EDIT_VIEW => '/discount-codes/:id',
        ] as $view => $path) {
            $viewCollection->add(
                $this->viewBuilderFactory
                    ->createViewBuilder($view, $path, 'sulu_admin.resource_tabs')
                    ->setOption('resourceKey', CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_CODES)
                    ->setOption('backView', CommerceAdminKeys::DISCOUNT_LIST_VIEW)
                    ->setOption('titleProperty', 'code')
            );

            $actions = [];
            if ($canEdit) {
                $actions[] = new ToolbarAction('sulu_admin.save');
            }
            if ($view === CommerceAdminKeys::DISCOUNT_EDIT_VIEW && $canEdit) {
                $actions[] = new ToolbarAction('sulu_admin.delete');
            }

            $viewCollection->add($this->document(
                $view . '.details',
                CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_CODES,
                CommerceAdminKeys::FORM_DISCOUNT_CODE,
                $actions,
                $view,
                $view === CommerceAdminKeys::DISCOUNT_ADD_VIEW ? CommerceAdminKeys::DISCOUNT_EDIT_VIEW : null,
            ));
        }

        $this->configureSeries($viewCollection, $canEdit);
        $this->configurePaymentTab($viewCollection);
    }

    #[\Override]
    public function getSecurityContexts(): array
    {
        return [
            'Sulu' => [
                FormAdminKeys::SECURITY_GROUP => [
                    CommerceAdminKeys::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
                    CommerceAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
                ],
            ],
        ];
    }

    /**
     * The one list holds both kinds: adding first asks which kind, opening a row asks the server which kind
     * it is. Both views then move on to the details view of that kind.
     */
    private function configureListRouting(ViewCollection $viewCollection): void
    {
        $kindViews = [
            'codeView' => CommerceAdminKeys::DISCOUNT_ADD_VIEW,
            'seriesView' => CommerceAdminKeys::SERIES_ADD_VIEW,
            'backView' => CommerceAdminKeys::DISCOUNT_LIST_VIEW,
        ];
        $openViews = [
            'resourceKey' => CommerceAdminKeys::RESOURCE_KEY_DISCOUNTS,
            'codeView' => CommerceAdminKeys::DISCOUNT_EDIT_VIEW,
            'seriesView' => CommerceAdminKeys::SERIES_EDIT_VIEW,
            'backView' => CommerceAdminKeys::DISCOUNT_LIST_VIEW,
        ];

        foreach ([
            [CommerceAdminKeys::DISCOUNT_KIND_VIEW, '/discounts/add', $kindViews],
            [CommerceAdminKeys::DISCOUNT_OPEN_VIEW, '/discounts/:id', $openViews],
        ] as [$view, $path, $options]) {
            $builder = $this->viewBuilderFactory->createViewBuilder($view, $path, $view);
            foreach ($options as $name => $value) {
                $builder->setOption($name, $value);
            }
            $viewCollection->add($builder);
        }
    }

    /**
     * Series of single-use codes: a series with its settings and its codes, and one code of a series, which can only
     * be switched off. The old address of the series list leads to the one list.
     */
    private function configureSeries(ViewCollection $viewCollection, bool $canEdit): void
    {
        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(CommerceAdminKeys::SERIES_LIST_VIEW, '/discount-code-series', 'yiggle_hive.redirect')
                ->setOption('view', CommerceAdminKeys::DISCOUNT_LIST_VIEW)
        );

        foreach ([
            CommerceAdminKeys::SERIES_ADD_VIEW => ['/discount-code-series/add', CommerceAdminKeys::FORM_DISCOUNT_SERIES_ADD],
            CommerceAdminKeys::SERIES_EDIT_VIEW => ['/discount-code-series/:id', CommerceAdminKeys::FORM_DISCOUNT_SERIES],
        ] as $view => [$path, $formKey]) {
            $viewCollection->add(
                $this->viewBuilderFactory
                    ->createViewBuilder($view, $path, 'sulu_admin.resource_tabs')
                    ->setOption('resourceKey', CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_SERIES)
                    ->setOption('backView', CommerceAdminKeys::DISCOUNT_LIST_VIEW)
                    ->setOption('titleProperty', 'name')
            );

            $actions = $canEdit ? [new ToolbarAction('sulu_admin.save')] : [];
            if ($view === CommerceAdminKeys::SERIES_EDIT_VIEW) {
                if ($canEdit) {
                    $actions[] = new ToolbarAction('sulu_admin.delete');
                }
                $actions[] = new ToolbarAction(CommerceAdminKeys::DOWNLOAD_CODES_ACTION);
            }

            $viewCollection->add($this->document(
                $view . '.details',
                CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_SERIES,
                $formKey,
                $actions,
                $view,
                $view === CommerceAdminKeys::SERIES_ADD_VIEW ? CommerceAdminKeys::SERIES_EDIT_VIEW : null,
            ));
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder(CommerceAdminKeys::SERIES_EDIT_VIEW . '.codes', '/codes')
                ->setResourceKey(CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_CODES)
                ->setListKey(CommerceAdminKeys::LIST_KEY_SERIES_CODES)
                ->setTabTitle('yiggle_hive.commerce.discount_series.codes')
                ->addListAdapters(['table'])
                ->addResourceStorePropertiesToListRequest([
                    'id' => 'series',
                ])
                ->setEditView(CommerceAdminKeys::SERIES_CODE_EDIT_VIEW)
                ->disableSelection()
                ->disableColumnOptions()
                ->setParent(CommerceAdminKeys::SERIES_EDIT_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(CommerceAdminKeys::SERIES_CODE_EDIT_VIEW, '/discount-series-codes/:id', 'sulu_admin.resource_tabs')
                ->setOption('resourceKey', CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_CODES)
                ->setOption('backView', CommerceAdminKeys::DISCOUNT_LIST_VIEW)
                ->setOption('titleProperty', 'code')
        );
        $viewCollection->add($this->document(
            CommerceAdminKeys::SERIES_CODE_EDIT_VIEW . '.details',
            CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_CODES,
            CommerceAdminKeys::FORM_SERIES_CODE,
            $canEdit ? [new ToolbarAction('sulu_admin.save')] : [],
            CommerceAdminKeys::SERIES_CODE_EDIT_VIEW,
        ));
    }

    /**
     * Payment settings of a form (ADR 015): its own tab, read and written through the form resource.
     */
    private function configurePaymentTab(ViewCollection $viewCollection): void
    {
        if (! $this->canForm(PermissionTypes::EDIT) || ! $this->canPayment(PermissionTypes::EDIT)) {
            return;
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(CommerceAdminKeys::PAYMENT_VIEW, '/payment', FormAdminKeys::SETTINGS_DOCUMENT_VIEW_TYPE)
                ->setOption('tabTitle', 'yiggle_hive.commerce.tabs.payment')
                ->setOption('tabOrder', FormAdminKeys::TAB_PAYMENT)
                ->setOption('resourceKey', FormAdminKeys::RESOURCE_KEY)
                ->setOption('formKey', FormSettingsTab::formKey(FormSettingsTab::PAYMENT))
                ->setOption('toolbarActions', [new ToolbarAction('sulu_admin.save'), new ToolbarAction('yiggle_hive.form_preview')])
                ->setParent(FormAdminKeys::EDIT_VIEW)
        );
    }

    /**
     * One record without a list: the id is a route default, so the navigation item opens it directly.
     */
    private function configureShopSettings(ViewCollection $viewCollection, bool $canEdit): void
    {
        $viewCollection->add(
            $this->viewBuilderFactory
                ->createResourceTabViewBuilder(CommerceAdminKeys::SHOP_SETTINGS_VIEW, '/shop-settings')
                ->setResourceKey(CommerceAdminKeys::RESOURCE_KEY_SHOP_SETTINGS)
                ->setTitleProperty('')
                ->setAttributeDefault('id', CommerceActivity::SHOP_SETTINGS_ID)
        );
        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(CommerceAdminKeys::SHOP_SETTINGS_VIEW . '.details', '/details', FormAdminKeys::SETTINGS_DOCUMENT_VIEW_TYPE)
                ->setOption('tabTitle', 'yiggle_hive.commerce.shop_settings.title')
                ->setOption('resourceKey', CommerceAdminKeys::RESOURCE_KEY_SHOP_SETTINGS)
                ->setOption('formKey', CommerceAdminKeys::FORM_SHOP_SETTINGS)
                ->setOption('toolbarActions', $canEdit ? [new ToolbarAction('sulu_admin.save')] : [])
                ->setParent(CommerceAdminKeys::SHOP_SETTINGS_VIEW)
        );

        if ($this->activityViewBuilderFactory?->hasActivityListPermission() === true) {
            $viewCollection->add(
                $this->activityViewBuilderFactory
                    ->createActivityListViewBuilder(CommerceAdminKeys::SHOP_SETTINGS_VIEW . '.activity', '/activities', CommerceAdminKeys::RESOURCE_KEY_SHOP_SETTINGS)
                    ->setParent(CommerceAdminKeys::SHOP_SETTINGS_VIEW)
            );
        }
    }

    /**
     * The details tab of a code or series as a settings document (ADR 024); an add view opens `$editView` once saved.
     *
     * @param list<ToolbarAction> $toolbarActions
     */
    private function document(string $name, string $resourceKey, string $formKey, array $toolbarActions, string $parent, ?string $editView = null): ViewBuilderInterface
    {
        $builder = $this->viewBuilderFactory
            ->createViewBuilder($name, '/details', FormAdminKeys::SETTINGS_DOCUMENT_VIEW_TYPE)
            ->setOption('tabTitle', 'sulu_admin.details')
            ->setOption('resourceKey', $resourceKey)
            ->setOption('formKey', $formKey)
            ->setOption('toolbarActions', $toolbarActions)
            ->setParent($parent);

        return $editView === null ? $builder : $builder->setOption('editView', $editView);
    }

    private function canForm(string $permission): bool
    {
        return $this->securityChecker->hasPermission(FormAdminPermissions::SECURITY_CONTEXT, $permission);
    }

    private function canPayment(string $permission): bool
    {
        return $this->securityChecker->hasPermission(CommerceAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            && $this->securityChecker->hasPermission(CommerceAdminKeys::SECURITY_CONTEXT, $permission);
    }

    private function canShopSettings(string $permission): bool
    {
        return $this->securityChecker->hasPermission(CommerceAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, PermissionTypes::VIEW)
            && $this->securityChecker->hasPermission(CommerceAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, $permission);
    }

    /**
     * @return array{empty: string, add?: string}
     */
    private static function emptyState(string $prefix, bool $canAdd): array
    {
        return $canAdd ? [
            'empty' => $prefix . 'empty',
            'add' => $prefix . 'add_first',
        ] : [
            'empty' => $prefix . 'empty',
        ];
    }
}
