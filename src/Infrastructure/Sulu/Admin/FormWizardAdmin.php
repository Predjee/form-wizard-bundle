<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('sulu.admin')]
final class FormWizardAdmin extends Admin
{
    private const array FORM_DETAIL_VIEWS = [
        FormWizardKeys::ADD_VIEW,
        FormWizardKeys::ADD_VIEW . '.details',
        FormWizardKeys::EDIT_VIEW,
        FormWizardKeys::EDIT_VIEW . '.details',
        FormWizardKeys::EDIT_VIEW . '.steps',
        FormWizardKeys::EDIT_VIEW . '.email',
        FormWizardKeys::EDIT_VIEW . '.submissions',
    ];

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
    ) {
    }

    // One parent item with sub items: Sulu marks an item active for every view path that starts with its own path.
    #[\Override]
    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        $children = [];
        if ($this->securityChecker->hasPermission(FormWizardKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            $manage = $this->navigationItem('yiggle_form_wizard.navigation.manage', FormWizardKeys::ROOT_VIEW, 10);
            // Adding and editing a form live outside /form-wizard, so the path prefix does not cover them.
            foreach (self::FORM_DETAIL_VIEWS as $view) {
                $manage->addChildView($view);
            }
            $children[] = $manage;
        }

        if ($this->securityChecker->hasPermission(FormWizardKeys::PROCESSING_SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            $children[] = $this->navigationItem('yiggle_form_wizard.navigation.processing', FormWizardKeys::PROCESSING_VIEW, 20);
        }

        if ($children === []) {
            return;
        }

        $parent = new NavigationItem('yiggle_form_wizard.navigation.forms');
        $parent->setIcon('su-list-check');
        $parent->setPosition(35);
        foreach ($children as $child) {
            $parent->addChild($child);
        }

        $navigationItemCollection->add($parent);
    }

    #[\Override]
    public function configureViews(ViewCollection $viewCollection): void
    {
        if ($this->securityChecker->hasPermission(FormWizardKeys::PROCESSING_SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            $this->configureProcessingViews($viewCollection);
        }

        if (! $this->securityChecker->hasPermission(FormWizardKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return;
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(FormWizardKeys::ROOT_VIEW, '/form-wizard', 'sulu_admin.tabs')
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder(FormWizardKeys::LIST_VIEW, '/forms')
                ->setResourceKey(FormWizardKeys::RESOURCE_KEY_FORMS)
                ->setListKey(FormWizardKeys::LIST_KEY_FORMS)
                ->setTitle('yiggle_form_wizard.forms')
                ->setTabTitle('yiggle_form_wizard.forms')
                ->addListAdapters(['table'])
                ->addToolbarActions([
                    new ToolbarAction('sulu_admin.add'),
                    new ToolbarAction('sulu_admin.delete'),
                ])
                ->setAddView(FormWizardKeys::ADD_VIEW)
                ->setEditView(FormWizardKeys::EDIT_VIEW)
                ->setParent(FormWizardKeys::ROOT_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(FormWizardKeys::ADD_VIEW, '/forms/add', 'sulu_admin.resource_tabs')
                ->setOption('resourceKey', FormWizardKeys::RESOURCE_KEY_FORMS)
                ->setOption('backView', FormWizardKeys::LIST_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createFormViewBuilder(FormWizardKeys::ADD_VIEW . '.details', '/details')
                ->setResourceKey(FormWizardKeys::RESOURCE_KEY_FORMS)
                ->setFormKey(FormWizardKeys::FORM_DETAILS)
                ->setTabTitle('sulu_admin.details')
                ->addToolbarActions([new ToolbarAction('sulu_admin.save')])
                ->setEditView(FormWizardKeys::EDIT_VIEW)
                ->setParent(FormWizardKeys::ADD_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(FormWizardKeys::EDIT_VIEW, '/forms/:id', 'sulu_admin.resource_tabs')
                ->setOption('resourceKey', FormWizardKeys::RESOURCE_KEY_FORMS)
                ->setOption('backView', FormWizardKeys::LIST_VIEW)
                ->setOption('titleProperty', 'title')
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createFormViewBuilder(FormWizardKeys::EDIT_VIEW . '.details', '/details')
                ->setResourceKey(FormWizardKeys::RESOURCE_KEY_FORMS)
                ->setFormKey(FormWizardKeys::FORM_DETAILS)
                ->setTabTitle('sulu_admin.details')
                ->addToolbarActions([new ToolbarAction('sulu_admin.save'), new ToolbarAction('sulu_admin.delete'), new ToolbarAction('yiggle_form_wizard.export')])
                ->setParent(FormWizardKeys::EDIT_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createFormViewBuilder(FormWizardKeys::EDIT_VIEW . '.steps', '/steps')
                ->setResourceKey(FormWizardKeys::RESOURCE_KEY_FORMS)
                ->setFormKey(FormWizardKeys::FORM_STEPS)
                ->setTabTitle('yiggle_form_wizard.tabs.steps')
                ->addToolbarActions([new ToolbarAction('sulu_admin.save')])
                ->setParent(FormWizardKeys::EDIT_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createFormViewBuilder(FormWizardKeys::EDIT_VIEW . '.email', '/email')
                ->setResourceKey(FormWizardKeys::RESOURCE_KEY_FORMS)
                ->setFormKey(FormWizardKeys::FORM_EMAIL)
                ->setTabTitle('yiggle_form_wizard.tabs.email')
                ->addToolbarActions([new ToolbarAction('sulu_admin.save'), new ToolbarAction('yiggle_form_wizard.test_mail')])
                ->setParent(FormWizardKeys::EDIT_VIEW)
                ->setOption('routerAttributesToFormRequest', ['id'])
                ->setOption('routerAttributesToFormMetadata', ['id'])
        );

        $this->addSubmissionsTab($viewCollection, FormWizardKeys::EDIT_VIEW);
    }

    #[\Override]
    public function getSecurityContexts(): array
    {
        return [
            'Sulu' => [
                'Form Wizard' => [
                    FormWizardKeys::SECURITY_CONTEXT => [
                        PermissionTypes::VIEW,
                        PermissionTypes::ADD,
                        PermissionTypes::EDIT,
                        PermissionTypes::DELETE,
                    ],
                    FormWizardKeys::SUBMISSIONS_SECURITY_CONTEXT => [
                        PermissionTypes::VIEW,
                        PermissionTypes::EDIT,
                    ],
                    FormWizardKeys::PROCESSING_SECURITY_CONTEXT => [
                        PermissionTypes::VIEW,
                        PermissionTypes::EDIT,
                        PermissionTypes::DELETE,
                    ],
                ],
            ],
        ];
    }

    #[\Override]
    public function getConfigKey(): string
    {
        return 'yiggle_form_wizard';
    }

    // Outside the /form-wizard path, so the "manage forms" item is not marked active on the dashboard.
    private function configureProcessingViews(ViewCollection $viewCollection): void
    {
        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(FormWizardKeys::PROCESSING_VIEW, '/form-processing', 'sulu_admin.tabs')
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(FormWizardKeys::PROCESSING_VIEW . '.overview', '/overview', FormWizardKeys::PROCESSING_OVERVIEW_VIEW_TYPE)
                ->setOption('tabTitle', 'yiggle_form_wizard.processing.tabs.overview')
                ->setParent(FormWizardKeys::PROCESSING_VIEW)
        );

        $failedActions = [];
        if ($this->securityChecker->hasPermission(FormWizardKeys::PROCESSING_SECURITY_CONTEXT, PermissionTypes::EDIT)) {
            $failedActions[] = new ToolbarAction('yiggle_form_wizard.retry_failed_message');
        }
        if ($this->securityChecker->hasPermission(FormWizardKeys::PROCESSING_SECURITY_CONTEXT, PermissionTypes::DELETE)) {
            $failedActions[] = new ToolbarAction('sulu_admin.delete');
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder(FormWizardKeys::PROCESSING_VIEW . '.failed', '/failed')
                ->setResourceKey(FormWizardKeys::RESOURCE_KEY_FAILED_MESSAGES)
                ->setListKey(FormWizardKeys::LIST_KEY_FAILED_MESSAGES)
                ->setTabTitle('yiggle_form_wizard.processing.tabs.failed')
                ->addListAdapters(['table'])
                ->addToolbarActions($failedActions)
                ->disableSearching()
                ->disablePagination()
                ->disableColumnOptions()
                ->setParent(FormWizardKeys::PROCESSING_VIEW)
        );

        $unconfirmedActions = $this->securityChecker->hasPermission(FormWizardKeys::SUBMISSIONS_SECURITY_CONTEXT, PermissionTypes::EDIT)
            ? [new ToolbarAction('yiggle_form_wizard.resend_confirmation')]
            : [];

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder(FormWizardKeys::PROCESSING_VIEW . '.unconfirmed', '/unconfirmed')
                ->setResourceKey(FormWizardKeys::RESOURCE_KEY_UNCONFIRMED)
                ->setListKey(FormWizardKeys::LIST_KEY_UNCONFIRMED)
                ->setTabTitle('yiggle_form_wizard.processing.tabs.unconfirmed')
                ->addListAdapters(['table'])
                ->addToolbarActions($unconfirmedActions)
                ->disableSearching()
                ->disablePagination()
                ->disableColumnOptions()
                ->setParent(FormWizardKeys::PROCESSING_VIEW)
        );
    }

    private function navigationItem(string $name, string $view, int $position): NavigationItem
    {
        $item = new NavigationItem($name);
        $item->setPosition($position);
        $item->setView($view);

        return $item;
    }

    // The submissions list shows personal data, so it has its own permission next to managing forms.
    private function addSubmissionsTab(ViewCollection $viewCollection, string $parent): void
    {
        if (! $this->securityChecker->hasPermission(FormWizardKeys::SUBMISSIONS_SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return;
        }

        $toolbarActions = $this->securityChecker->hasPermission(FormWizardKeys::SUBMISSIONS_SECURITY_CONTEXT, PermissionTypes::EDIT)
            ? [new ToolbarAction('yiggle_form_wizard.resend_confirmation')]
            : [];

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder($parent . '.submissions', '/submissions')
                ->setResourceKey(FormWizardKeys::RESOURCE_KEY_SUBMISSIONS)
                ->setListKey(FormWizardKeys::LIST_KEY_SUBMISSIONS)
                ->setTabTitle('yiggle_form_wizard.submissions.tab')
                ->addListAdapters(['table'])
                ->addRouterAttributesToListRequest(['id'])
                ->addToolbarActions($toolbarActions)
                ->disableColumnOptions()
                ->setParent($parent)
        );
    }
}
