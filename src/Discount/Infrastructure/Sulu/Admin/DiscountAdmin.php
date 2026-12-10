<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Infrastructure\Sulu\Admin;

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
use Yiggle\Hive\Discount\Application\Admin\DiscountAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;

/**
 * The discount codes as a menu item under Yiggle Hive, guarded by the payment permission. Only registered with
 * commerce enabled.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class DiscountAdmin extends Admin
{
    /**
     * Sulu's table with an empty state that says what to add (assets/admin/shared/EmptyStateTableAdapter.js).
     */
    private const string LIST_ADAPTER = 'hive_table';

    private const array DISCOUNT_DETAIL_VIEWS = [
        DiscountAdminKeys::DISCOUNT_KIND_VIEW,
        DiscountAdminKeys::DISCOUNT_OPEN_VIEW,
        DiscountAdminKeys::DISCOUNT_ADD_VIEW,
        DiscountAdminKeys::DISCOUNT_ADD_VIEW . '.details',
        DiscountAdminKeys::DISCOUNT_EDIT_VIEW,
        DiscountAdminKeys::DISCOUNT_EDIT_VIEW . '.details',
        DiscountAdminKeys::SERIES_ADD_VIEW,
        DiscountAdminKeys::SERIES_ADD_VIEW . '.details',
        DiscountAdminKeys::SERIES_EDIT_VIEW,
        DiscountAdminKeys::SERIES_EDIT_VIEW . '.details',
        DiscountAdminKeys::SERIES_EDIT_VIEW . '.codes',
        DiscountAdminKeys::SERIES_CODE_EDIT_VIEW,
        DiscountAdminKeys::SERIES_CODE_EDIT_VIEW . '.details',
    ];

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
    ) {
    }

    // After the form admin, which adds the Yiggle Hive navigation item and the form views.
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
        if (! $navigationItemCollection->has(FormAdminKeys::NAVIGATION_ITEM) || ! $this->canForm(PermissionTypes::VIEW) || ! $this->canPayment(PermissionTypes::VIEW)) {
            return;
        }

        $codes = new NavigationItem(DiscountAdminKeys::NAVIGATION_DISCOUNT_CODES);
        $codes->setPosition(12);
        $codes->setView(DiscountAdminKeys::DISCOUNT_LIST_VIEW);
        $codes->setChildViews(self::DISCOUNT_DETAIL_VIEWS);
        $navigationItemCollection->get(FormAdminKeys::NAVIGATION_ITEM)->addChild($codes);
    }

    #[\Override]
    public function configureViews(ViewCollection $viewCollection): void
    {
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
                ->createListViewBuilder(DiscountAdminKeys::DISCOUNT_LIST_VIEW, '/discount-codes')
                ->setResourceKey(DiscountAdminKeys::RESOURCE_KEY_DISCOUNTS)
                ->setListKey(DiscountAdminKeys::LIST_KEY_DISCOUNTS)
                ->setTitle('yiggle_hive.commerce.discount_codes.title')
                ->addListAdapters([self::LIST_ADAPTER])
                ->addAdapterOptions([
                    self::LIST_ADAPTER => self::emptyState('yiggle_hive.commerce.discount_codes.', $canEdit),
                ])
                ->addToolbarActions($listActions)
                ->setAddView(DiscountAdminKeys::DISCOUNT_KIND_VIEW)
                ->setEditView(DiscountAdminKeys::DISCOUNT_OPEN_VIEW)
                ->disableColumnOptions()
        );
        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(DiscountAdminKeys::LEGACY_DISCOUNT_LIST_VIEW, '/form-wizard/discount-codes', 'yiggle_hive.redirect')
                ->setOption('view', DiscountAdminKeys::DISCOUNT_LIST_VIEW)
        );
        $this->configureListRouting($viewCollection);

        foreach ([
            DiscountAdminKeys::DISCOUNT_ADD_VIEW => '/discount-codes/add',
            DiscountAdminKeys::DISCOUNT_EDIT_VIEW => '/discount-codes/:id',
        ] as $view => $path) {
            $viewCollection->add(
                $this->viewBuilderFactory
                    ->createViewBuilder($view, $path, 'sulu_admin.resource_tabs')
                    ->setOption('resourceKey', DiscountAdminKeys::RESOURCE_KEY_DISCOUNT_CODES)
                    ->setOption('backView', DiscountAdminKeys::DISCOUNT_LIST_VIEW)
                    ->setOption('titleProperty', 'code')
            );

            $actions = [];
            if ($canEdit) {
                $actions[] = new ToolbarAction('sulu_admin.save');
            }
            if ($view === DiscountAdminKeys::DISCOUNT_EDIT_VIEW && $canEdit) {
                $actions[] = new ToolbarAction('sulu_admin.delete');
            }

            $viewCollection->add($this->document(
                $view . '.details',
                DiscountAdminKeys::RESOURCE_KEY_DISCOUNT_CODES,
                DiscountAdminKeys::FORM_DISCOUNT_CODE,
                $actions,
                $view,
                $view === DiscountAdminKeys::DISCOUNT_ADD_VIEW ? DiscountAdminKeys::DISCOUNT_EDIT_VIEW : null,
            ));
        }

        $this->configureSeries($viewCollection, $canEdit);
    }

    /**
     * The one list holds both kinds: adding first asks which kind, opening a row asks the server which kind
     * it is. Both views then move on to the details view of that kind.
     */
    private function configureListRouting(ViewCollection $viewCollection): void
    {
        $kindViews = [
            'codeView' => DiscountAdminKeys::DISCOUNT_ADD_VIEW,
            'seriesView' => DiscountAdminKeys::SERIES_ADD_VIEW,
            'backView' => DiscountAdminKeys::DISCOUNT_LIST_VIEW,
        ];
        $openViews = [
            'resourceKey' => DiscountAdminKeys::RESOURCE_KEY_DISCOUNTS,
            'codeView' => DiscountAdminKeys::DISCOUNT_EDIT_VIEW,
            'seriesView' => DiscountAdminKeys::SERIES_EDIT_VIEW,
            'backView' => DiscountAdminKeys::DISCOUNT_LIST_VIEW,
        ];

        foreach ([
            [DiscountAdminKeys::DISCOUNT_KIND_VIEW, '/discounts/add', $kindViews],
            [DiscountAdminKeys::DISCOUNT_OPEN_VIEW, '/discounts/:id', $openViews],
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
                ->createViewBuilder(DiscountAdminKeys::SERIES_LIST_VIEW, '/discount-code-series', 'yiggle_hive.redirect')
                ->setOption('view', DiscountAdminKeys::DISCOUNT_LIST_VIEW)
        );

        foreach ([
            DiscountAdminKeys::SERIES_ADD_VIEW => ['/discount-code-series/add', DiscountAdminKeys::FORM_DISCOUNT_SERIES_ADD],
            DiscountAdminKeys::SERIES_EDIT_VIEW => ['/discount-code-series/:id', DiscountAdminKeys::FORM_DISCOUNT_SERIES],
        ] as $view => [$path, $formKey]) {
            $viewCollection->add(
                $this->viewBuilderFactory
                    ->createViewBuilder($view, $path, 'sulu_admin.resource_tabs')
                    ->setOption('resourceKey', DiscountAdminKeys::RESOURCE_KEY_DISCOUNT_SERIES)
                    ->setOption('backView', DiscountAdminKeys::DISCOUNT_LIST_VIEW)
                    ->setOption('titleProperty', 'name')
            );

            $actions = $canEdit ? [new ToolbarAction('sulu_admin.save')] : [];
            if ($view === DiscountAdminKeys::SERIES_EDIT_VIEW) {
                if ($canEdit) {
                    $actions[] = new ToolbarAction('sulu_admin.delete');
                }
                $actions[] = new ToolbarAction(DiscountAdminKeys::DOWNLOAD_CODES_ACTION);
            }

            $viewCollection->add($this->document(
                $view . '.details',
                DiscountAdminKeys::RESOURCE_KEY_DISCOUNT_SERIES,
                $formKey,
                $actions,
                $view,
                $view === DiscountAdminKeys::SERIES_ADD_VIEW ? DiscountAdminKeys::SERIES_EDIT_VIEW : null,
            ));
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder(DiscountAdminKeys::SERIES_EDIT_VIEW . '.codes', '/codes')
                ->setResourceKey(DiscountAdminKeys::RESOURCE_KEY_DISCOUNT_CODES)
                ->setListKey(DiscountAdminKeys::LIST_KEY_SERIES_CODES)
                ->setTabTitle('yiggle_hive.commerce.discount_series.codes')
                ->addListAdapters(['table'])
                ->addResourceStorePropertiesToListRequest([
                    'id' => 'series',
                ])
                ->setEditView(DiscountAdminKeys::SERIES_CODE_EDIT_VIEW)
                ->disableSelection()
                ->disableColumnOptions()
                ->setParent(DiscountAdminKeys::SERIES_EDIT_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(DiscountAdminKeys::SERIES_CODE_EDIT_VIEW, '/discount-series-codes/:id', 'sulu_admin.resource_tabs')
                ->setOption('resourceKey', DiscountAdminKeys::RESOURCE_KEY_DISCOUNT_CODES)
                ->setOption('backView', DiscountAdminKeys::DISCOUNT_LIST_VIEW)
                ->setOption('titleProperty', 'code')
        );
        $viewCollection->add($this->document(
            DiscountAdminKeys::SERIES_CODE_EDIT_VIEW . '.details',
            DiscountAdminKeys::RESOURCE_KEY_DISCOUNT_CODES,
            DiscountAdminKeys::FORM_SERIES_CODE,
            $canEdit ? [new ToolbarAction('sulu_admin.save')] : [],
            DiscountAdminKeys::SERIES_CODE_EDIT_VIEW,
        ));
    }

    /**
     * The details tab of a code or series as a settings document; an add view opens `$editView` once saved.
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
        return $this->securityChecker->hasPermission(PaymentAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            && $this->securityChecker->hasPermission(PaymentAdminKeys::SECURITY_CONTEXT, $permission);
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
