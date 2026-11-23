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
    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
    ) {
    }

    #[\Override]
    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if ($this->securityChecker->hasPermission(FormWizardKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            $item = new NavigationItem('yiggle_form_wizard.navigation.forms');
            $item->setIcon('su-list-check');
            $item->setPosition(35);
            $item->setView(FormWizardKeys::ROOT_VIEW);

            $navigationItemCollection->add($item);
        }

        if ($this->securityChecker->hasPermission(FormWizardKeys::REPORTS_SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            $item = new NavigationItem('yiggle_form_wizard.navigation.reports');
            $item->setIcon('su-chart');
            $item->setPosition(36);
            $item->setView(FormWizardKeys::REPORTS_LIST_VIEW);

            $navigationItemCollection->add($item);
        }
    }

    #[\Override]
    public function configureViews(ViewCollection $viewCollection): void
    {
        if ($this->securityChecker->hasPermission(FormWizardKeys::REPORTS_SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            $this->configureReportViews($viewCollection);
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
                    FormWizardKeys::REPORTS_SECURITY_CONTEXT => [
                        PermissionTypes::VIEW,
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

    // Reports have their own resource, so a role with only the report permission never loads the form itself.
    private function configureReportViews(ViewCollection $viewCollection): void
    {
        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder(FormWizardKeys::REPORTS_LIST_VIEW, '/form-wizard-reports')
                ->setResourceKey(FormWizardKeys::RESOURCE_KEY_REPORTS)
                ->setListKey(FormWizardKeys::LIST_KEY_REPORTS)
                ->setTitle('yiggle_form_wizard.reports.title')
                ->addListAdapters(['table'])
                ->disableSelection()
                ->disableSearching()
                ->disablePagination()
                ->setEditView(FormWizardKeys::REPORT_VIEW)
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(FormWizardKeys::REPORT_VIEW, '/form-wizard-reports/:id', 'sulu_admin.resource_tabs')
                ->setOption('resourceKey', FormWizardKeys::RESOURCE_KEY_REPORTS)
                ->setOption('backView', FormWizardKeys::REPORTS_LIST_VIEW)
                ->setOption('titleProperty', 'title')
        );

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createListViewBuilder(FormWizardKeys::REPORT_VIEW . '.overview', '/overview')
                ->setResourceKey(FormWizardKeys::RESOURCE_KEY_REPORT_ROWS)
                ->setListKey(FormWizardKeys::LIST_KEY_REPORT_ROWS)
                ->setTabTitle('yiggle_form_wizard.reports.overview')
                ->addListAdapters(['table'])
                ->addRouterAttributesToListRequest(['id'])
                ->disableSelection()
                ->disableSearching()
                ->disablePagination()
                ->disableColumnOptions()
                ->setParent(FormWizardKeys::REPORT_VIEW)
        );

        $this->addSubmissionsTab($viewCollection, FormWizardKeys::REPORT_VIEW);
    }

    // The same list is a tab of a form and of its report, so a role without form management still reaches it.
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
