<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;

/**
 * Discount codes tab next to the form list and the payment tab of a form, guarded by the payment permission (ADR 006,
 * "permissions per task"). Only registered with commerce enabled.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class CommerceAdmin extends Admin
{
    private const array DETAIL_VIEWS = [
        CommerceAdminKeys::DISCOUNT_ADD_VIEW,
        CommerceAdminKeys::DISCOUNT_ADD_VIEW . '.details',
        CommerceAdminKeys::DISCOUNT_EDIT_VIEW,
        CommerceAdminKeys::DISCOUNT_EDIT_VIEW . '.details',
        CommerceAdminKeys::PAYMENT_VIEW,
    ];

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly SecurityCheckerInterface $securityChecker,
    ) {
    }

    // After the form admin, so the tab comes after the form list.
    #[\Override]
    public static function getPriority(): int
    {
        return 10;
    }

    // Adding and editing a code live outside /form-wizard, so the path prefix of "manage forms" does not cover them.
    #[\Override]
    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (! $navigationItemCollection->has(FormAdminKeys::NAVIGATION_ITEM)) {
            return;
        }

        $manage = $navigationItemCollection->get(FormAdminKeys::NAVIGATION_ITEM)
            ->findChildren(new NavigationItem(FormAdminKeys::NAVIGATION_MANAGE));
        foreach (self::DETAIL_VIEWS as $view) {
            $manage?->addChildView($view);
        }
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
                ->createListViewBuilder(CommerceAdminKeys::DISCOUNT_LIST_VIEW, '/discount-codes')
                ->setResourceKey(CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_CODES)
                ->setListKey(CommerceAdminKeys::LIST_KEY_DISCOUNT_CODES)
                ->setTabTitle('yiggle_form_wizard.commerce.discount_codes.title')
                ->addListAdapters(['table'])
                ->addToolbarActions($listActions)
                ->setAddView(CommerceAdminKeys::DISCOUNT_ADD_VIEW)
                ->setEditView(CommerceAdminKeys::DISCOUNT_EDIT_VIEW)
                ->disableColumnOptions()
                ->setParent(FormAdminKeys::ROOT_VIEW)
        );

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

            $details = $this->viewBuilderFactory->createFormViewBuilder($view . '.details', '/details');
            if ($view === CommerceAdminKeys::DISCOUNT_ADD_VIEW) {
                $details->setEditView(CommerceAdminKeys::DISCOUNT_EDIT_VIEW);
            }
            $viewCollection->add(
                $details
                    ->setResourceKey(CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_CODES)
                    ->setFormKey(CommerceAdminKeys::FORM_DISCOUNT_CODE)
                    ->setTabTitle('sulu_admin.details')
                    ->addToolbarActions($actions)
                    ->setParent($view)
            );
        }

        $this->configurePaymentTab($viewCollection);
    }

    #[\Override]
    public function getSecurityContexts(): array
    {
        return [
            'Sulu' => [
                'Form Wizard' => [
                    CommerceAdminKeys::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
                ],
            ],
        ];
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
                ->createFormViewBuilder(CommerceAdminKeys::PAYMENT_VIEW, '/payment')
                ->setResourceKey(FormAdminKeys::RESOURCE_KEY)
                ->setFormKey(FormSettingsTab::formKey(FormSettingsTab::PAYMENT))
                ->setTabTitle('yiggle_form_wizard.commerce.tabs.payment')
                ->setTabOrder(FormAdminKeys::TAB_PAYMENT)
                ->addToolbarActions([new ToolbarAction('sulu_admin.save'), new ToolbarAction('yiggle_form_wizard.form_preview')])
                ->setParent(FormAdminKeys::EDIT_VIEW)
        );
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
}
