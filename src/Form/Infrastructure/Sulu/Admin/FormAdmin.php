<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Admin;

use Sulu\Bundle\ActivityBundle\Infrastructure\Sulu\Admin\View\ActivityViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Bundle\ReferenceBundle\Infrastructure\Sulu\Admin\View\ReferenceViewBuilderFactoryInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Commerce\CommerceFeature;
use Yiggle\Hive\Form\Application\Kind\FormKindInterface;
use Yiggle\Hive\Form\Application\Kind\FormKindRegistry;

/**
 * Owns the shared "Forms" menu item and the form views. Other contexts run after it (lower priority) and hang their
 * sub items and tabs onto it.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class FormAdmin extends Admin
{
    private const array FORM_DETAIL_VIEWS = [
        FormAdminKeys::ADD_VIEW,
        FormAdminKeys::ADD_VIEW . '.details',
        FormAdminKeys::EDIT_VIEW,
        FormAdminKeys::EDIT_VIEW . '.details',
        FormAdminKeys::OVERVIEW_VIEW,
        FormAdminKeys::EDIT_VIEW . '.steps',
        FormAdminKeys::EDIT_VIEW . '.email',
        self::INSIGHTS_VIEW,
        self::INSIGHTS_VIEW . '.activity',
        self::INSIGHTS_VIEW . '.reference',
        self::PERMISSIONS_VIEW,
    ];

    private const string INSIGHTS_VIEW = FormAdminKeys::EDIT_VIEW . '.insights';

    private const string PERMISSIONS_VIEW = FormAdminKeys::EDIT_VIEW . '.permissions';

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly CommerceFeature $commerce = new CommerceFeature(true),
        private readonly ?ActivityViewBuilderFactoryInterface $activityViewBuilderFactory = null,
        private readonly ?ReferenceViewBuilderFactoryInterface $referenceViewBuilderFactory = null,
        private readonly FormKindRegistry $kinds = new FormKindRegistry(),
        #[Autowire(param: 'kernel.debug')]
        private readonly bool $debug = false,
    ) {
    }

    // Sulu runs admins by descending priority. Order: Form 40, Submission 30, Webhook 20, Commerce 10, Processing 5;
    // it fixes the tab order of the form and the order of the permission list.
    #[\Override]
    public static function getPriority(): int
    {
        return 40;
    }

    // Always registered: Sulu drops a parent item that ends up without children.
    #[\Override]
    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        $parent = new NavigationItem(FormAdminKeys::NAVIGATION_ITEM);
        $parent->setIcon('su-list-check');
        $parent->setPosition(35);
        $navigationItemCollection->add($parent);

        if (! $this->canView()) {
            return;
        }

        $manage = new NavigationItem(FormAdminKeys::NAVIGATION_MANAGE);
        $manage->setPosition(10);
        $manage->setView(FormAdminKeys::ROOT_VIEW);
        // Adding and editing a form live outside /form-wizard, so the path prefix does not cover them.
        $manage->setChildViews(self::FORM_DETAIL_VIEWS);
        $parent->addChild($manage);

        foreach ($this->navigableKinds() as $key => $kind) {
            $navigation = $kind->navigation();
            \assert($navigation !== null);
            $item = new NavigationItem($navigation->label);
            $item->setIcon($navigation->icon);
            $item->setPosition($navigation->position);
            $item->setView(self::kindListView($key));
            $item->setChildViews([self::kindAddView($key), self::kindAddView($key) . '.details']);
            $navigationItemCollection->add($item);
        }
    }

    #[\Override]
    public function configureViews(ViewCollection $viewCollection): void
    {
        if (! $this->canView()) {
            return;
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(FormAdminKeys::ROOT_VIEW, '/form-wizard', 'sulu_admin.tabs')
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder(FormAdminKeys::LIST_VIEW, '/forms')
                ->setResourceKey(FormAdminKeys::RESOURCE_KEY)
                ->setListKey(FormAdminKeys::LIST_KEY)
                ->setTitle('yiggle_hive.form.forms')
                ->setTabTitle('yiggle_hive.form.forms')
                ->addListAdapters(['table'])
                ->addToolbarActions($this->actions([
                    PermissionTypes::ADD => 'sulu_admin.add',
                    PermissionTypes::DELETE => 'sulu_admin.delete',
                ]))
                ->setAddView(FormAdminKeys::ADD_VIEW)
                ->setEditView(FormAdminKeys::EDIT_VIEW)
                ->setParent(FormAdminKeys::ROOT_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(FormAdminKeys::ADD_VIEW, '/forms/add', 'sulu_admin.resource_tabs')
                ->setOption('resourceKey', FormAdminKeys::RESOURCE_KEY)
                ->setOption('backView', FormAdminKeys::LIST_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createFormViewBuilder(FormAdminKeys::ADD_VIEW . '.details', '/details')
                ->setResourceKey(FormAdminKeys::RESOURCE_KEY)
                ->setFormKey(FormAdminKeys::FORM_ADD)
                ->setTabTitle('yiggle_hive.form.tabs.settings')
                ->addToolbarActions([new ToolbarAction('sulu_admin.save')])
                ->setEditView(FormAdminKeys::EDIT_VIEW)
                ->setParent(FormAdminKeys::ADD_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(FormAdminKeys::EDIT_VIEW, '/forms/:id', 'sulu_admin.resource_tabs')
                ->setOption('resourceKey', FormAdminKeys::RESOURCE_KEY)
                ->setOption('backView', FormAdminKeys::LIST_VIEW)
                ->setOption('titleProperty', 'title')
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createFormViewBuilder(FormAdminKeys::EDIT_VIEW . '.details', '/details')
                ->setResourceKey(FormAdminKeys::RESOURCE_KEY)
                ->setFormKey(FormSettingsTab::formKey(FormSettingsTab::SETTINGS))
                ->setTabTitle('yiggle_hive.form.tabs.settings')
                ->setTabOrder(FormAdminKeys::TAB_SETTINGS)
                ->addToolbarActions([...$this->actions([
                    PermissionTypes::EDIT => 'sulu_admin.save',
                    PermissionTypes::DELETE => 'sulu_admin.delete',
                ]), new ToolbarAction('yiggle_hive.form_preview')])
                ->setParent(FormAdminKeys::EDIT_VIEW)
        );

        // A preview of the settings tab on the settings document (ADR 024), for development until the tab moves.
        if ($this->debug) {
            $viewCollection->add(
                $this->viewBuilderFactory
                    ->createViewBuilder(FormAdminKeys::EDIT_VIEW . '.settings_document', '/settings-preview', FormAdminKeys::SETTINGS_DOCUMENT_VIEW_TYPE)
                    ->setOption('tabTitle', 'yiggle_hive.form.tabs.settings_preview')
                    ->setOption('tabOrder', FormAdminKeys::TAB_SETTINGS + 1)
                    ->setOption('resourceKey', FormAdminKeys::RESOURCE_KEY)
                    ->setOption('formKey', FormSettingsTab::formKey(FormSettingsTab::SETTINGS))
                    ->setParent(FormAdminKeys::EDIT_VIEW)
            );
        }

        // Read only: no toolbar actions, the tabs it links to save their own data (ADR 017).
        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(FormAdminKeys::OVERVIEW_VIEW, '/overview', FormAdminKeys::OVERVIEW_VIEW_TYPE)
                ->setOption('tabTitle', 'yiggle_hive.form.tabs.overview')
                ->setOption('tabOrder', FormAdminKeys::TAB_OVERVIEW)
                ->setOption('resourceKey', FormAdminKeys::RESOURCE_KEY)
                ->setParent(FormAdminKeys::EDIT_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createFormViewBuilder(FormAdminKeys::EDIT_VIEW . '.steps', '/steps')
                ->setResourceKey(FormAdminKeys::RESOURCE_KEY)
                ->setFormKey(FormAdminKeys::FORM_STEPS)
                ->addRouterAttributesToFormMetadata(['id'])
                ->setTabTitle('yiggle_hive.form.tabs.steps')
                ->setTabOrder(FormAdminKeys::TAB_STEPS)
                ->addToolbarActions([...$this->actions([
                    PermissionTypes::EDIT => 'sulu_admin.save',
                ]), new ToolbarAction('yiggle_hive.form_preview')])
                ->setParent(FormAdminKeys::EDIT_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createFormViewBuilder(FormAdminKeys::EDIT_VIEW . '.email', '/email')
                ->setResourceKey(FormAdminKeys::RESOURCE_KEY)
                ->setFormKey(FormSettingsTab::formKey(FormSettingsTab::EMAILS))
                ->setTabTitle('yiggle_hive.form.tabs.email')
                ->setTabOrder(FormAdminKeys::TAB_EMAILS)
                ->addToolbarActions([
                    ...$this->actions([
                        PermissionTypes::EDIT => 'sulu_admin.save',
                    ]), new ToolbarAction('yiggle_hive.mail_preview'), ...$this->actions([
                        PermissionTypes::ADD => 'yiggle_hive.test_mail',
                    ])])
                ->setParent(FormAdminKeys::EDIT_VIEW)
                ->setOption('routerAttributesToFormRequest', ['id'])
                ->setOption('routerAttributesToFormMetadata', ['id'])
        );

        $this->configureInsightsViews($viewCollection);
        $this->configurePermissionsView($viewCollection);
        $this->configureKindViews($viewCollection);
    }

    #[\Override]
    public function getSecurityContexts(): array
    {
        return [
            'Sulu' => [
                'Form Wizard' => [
                    FormAdminPermissions::SECURITY_CONTEXT => [
                        PermissionTypes::VIEW,
                        PermissionTypes::ADD,
                        PermissionTypes::EDIT,
                        PermissionTypes::DELETE,
                        PermissionTypes::SECURITY,
                    ],
                ],
            ],
        ];
    }

    /**
     * Read by the admin JavaScript, also when the commerce module is off.
     *
     * @return array{commerceEnabled: bool}
     */
    #[\Override]
    public function getConfig(): array
    {
        return [
            'commerceEnabled' => $this->commerce->isEnabled(),
        ];
    }

    #[\Override]
    public function getConfigKey(): string
    {
        return 'yiggle_hive';
    }

    /**
     * A list and an add view per form kind with a menu item; editing uses the form views above.
     */
    private function configureKindViews(ViewCollection $viewCollection): void
    {
        foreach ($this->navigableKinds() as $key => $kind) {
            $viewCollection->add(
                $this->viewBuilderFactory
                    ->createListViewBuilder(self::kindListView($key), '/form-kinds/' . $key)
                    ->setResourceKey(FormAdminKeys::RESOURCE_KEY)
                    ->setListKey(FormAdminKeys::LIST_KEY)
                    ->setTitle($kind->label())
                    ->addListAdapters(['table'])
                    ->addRequestParameters([
                        'kind' => $key,
                    ])
                    ->addToolbarActions($this->actions([
                        PermissionTypes::ADD => 'sulu_admin.add',
                        PermissionTypes::DELETE => 'sulu_admin.delete',
                    ]))
                    ->setAddView(self::kindAddView($key))
                    ->setEditView(FormAdminKeys::EDIT_VIEW)
            );

            $viewCollection->add(
                $this->viewBuilderFactory
                    ->createViewBuilder(self::kindAddView($key), '/form-kinds/' . $key . '/add', 'sulu_admin.resource_tabs')
                    ->setOption('resourceKey', FormAdminKeys::RESOURCE_KEY)
                    ->setOption('backView', self::kindListView($key))
            );

            $viewCollection->add(
                $this->viewBuilderFactory
                    ->createFormViewBuilder(self::kindAddView($key) . '.details', '/details')
                    ->setResourceKey(FormAdminKeys::RESOURCE_KEY)
                    ->setFormKey(FormAdminKeys::FORM_ADD)
                    ->setTabTitle('yiggle_hive.form.tabs.settings')
                    ->addRequestParameters([
                        'kind' => $key,
                    ])
                    ->addToolbarActions([new ToolbarAction('sulu_admin.save')])
                    ->setEditView(FormAdminKeys::EDIT_VIEW)
                    ->setParent(self::kindAddView($key))
            );
        }
    }

    /**
     * @return array<string, FormKindInterface>
     */
    private function navigableKinds(): array
    {
        return array_filter($this->kinds->all(), static fn (FormKindInterface $kind): bool => $kind->navigation() !== null);
    }

    private static function kindListView(string $key): string
    {
        return FormAdminKeys::LIST_VIEW . '.kind.' . $key;
    }

    private static function kindAddView(string $key): string
    {
        return FormAdminKeys::ADD_VIEW . '.kind.' . $key;
    }

    private function canView(): bool
    {
        return $this->securityChecker->hasPermission(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW);
    }

    /**
     * Only the actions the user may perform, so a view-only user is not offered a button that would fail.
     *
     * @param array<string, string> $actionsByPermission
     *
     * @return list<ToolbarAction>
     */
    private function actions(array $actionsByPermission): array
    {
        $actions = [];
        foreach ($actionsByPermission as $permission => $action) {
            if ($this->securityChecker->hasPermission(FormAdminPermissions::SECURITY_CONTEXT, $permission)) {
                $actions[] = new ToolbarAction($action);
            }
        }

        return $actions;
    }

    /**
     * Sulu's "Insights" tab, as on media: who changed the form (ADR 004 activity) and which pages embed it
     * (references). Last tab, after the tabs other contexts add; hidden without either bundle or permission.
     */
    private function configureInsightsViews(ViewCollection $viewCollection): void
    {
        $activity = $this->activityViewBuilderFactory?->hasActivityListPermission() === true
            ? $this->activityViewBuilderFactory
            : null;
        $references = $this->referenceViewBuilderFactory?->hasReferenceListPermission() === true
            ? $this->referenceViewBuilderFactory
            : null;

        if ($activity === null && $references === null) {
            return;
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createResourceTabViewBuilder(self::INSIGHTS_VIEW, '/insights')
                ->setResourceKey(FormAdminKeys::RESOURCE_KEY)
                ->setTabOrder(FormAdminKeys::TAB_INSIGHTS)
                ->setTabTitle('sulu_admin.insights')
                ->setTitleProperty('')
                ->setParent(FormAdminKeys::EDIT_VIEW)
        );

        if ($activity !== null) {
            $viewCollection->add(
                $activity
                    ->createActivityListViewBuilder(self::INSIGHTS_VIEW . '.activity', '/activities', FormAdminKeys::RESOURCE_KEY)
                    ->setParent(self::INSIGHTS_VIEW)
            );
        }

        if ($references !== null) {
            $viewCollection->add(
                $references
                    ->createReferenceListViewBuilder(self::INSIGHTS_VIEW . '.reference', '/references', FormAdminKeys::RESOURCE_KEY)
                    ->setParent(self::INSIGHTS_VIEW)
            );
        }
    }

    /**
     * Sulu's own permissions form, as on pages: a form without permissions of its own follows the roles (ADR 006).
     */
    private function configurePermissionsView(ViewCollection $viewCollection): void
    {
        if (! $this->securityChecker->hasPermission(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::SECURITY)) {
            return;
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createFormViewBuilder(self::PERMISSIONS_VIEW, '/permissions')
                ->setResourceKey('permissions')
                ->setFormKey('permission_details')
                ->addRequestParameters([
                    'resourceKey' => FormAdminKeys::RESOURCE_KEY,
                ])
                ->setTabTitle('sulu_security.permissions')
                ->setTabOrder(FormAdminKeys::TAB_PERMISSIONS)
                ->addToolbarActions([new ToolbarAction('sulu_admin.save')])
                ->setTitleVisible(true)
                ->setParent(FormAdminKeys::EDIT_VIEW)
        );
    }
}
