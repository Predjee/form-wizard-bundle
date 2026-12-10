<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Infrastructure\Sulu\Admin;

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
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;

/**
 * The payment tab of a form, guarded by the payment permission. Only registered with commerce enabled.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class PaymentAdmin extends Admin
{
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

    #[\Override]
    public function configureNavigationItems(NavigationItemCollection $navigationItemCollection): void
    {
        if (! $navigationItemCollection->has(FormAdminKeys::NAVIGATION_ITEM)) {
            return;
        }

        $navigationItemCollection->get(FormAdminKeys::NAVIGATION_ITEM)
            ->findChildren(new NavigationItem(FormAdminKeys::NAVIGATION_MANAGE))
            ?->addChildView(PaymentAdminKeys::PAYMENT_VIEW);
    }

    #[\Override]
    public function configureViews(ViewCollection $viewCollection): void
    {
        if ($this->canForm(PermissionTypes::VIEW) && $this->canPayment(PermissionTypes::VIEW)) {
            $this->configurePaymentTab($viewCollection);
        }
    }

    #[\Override]
    public function getSecurityContexts(): array
    {
        return [
            'Sulu' => [
                FormAdminKeys::SECURITY_GROUP => [
                    PaymentAdminKeys::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
                ],
            ],
        ];
    }

    /**
     * Payment settings of a form: its own tab, read and written through the form resource.
     */
    private function configurePaymentTab(ViewCollection $viewCollection): void
    {
        if (! $this->canForm(PermissionTypes::EDIT) || ! $this->canPayment(PermissionTypes::EDIT)) {
            return;
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createViewBuilder(PaymentAdminKeys::PAYMENT_VIEW, '/payment', FormAdminKeys::SETTINGS_DOCUMENT_VIEW_TYPE)
                ->setOption('tabTitle', 'yiggle_hive.commerce.tabs.payment')
                ->setOption('tabOrder', FormAdminKeys::TAB_PAYMENT)
                ->setOption('resourceKey', FormAdminKeys::RESOURCE_KEY)
                ->setOption('formKey', FormSettingsTab::formKey(FormSettingsTab::PAYMENT))
                ->setOption('toolbarActions', [new ToolbarAction('sulu_admin.save'), new ToolbarAction('yiggle_hive.form_preview')])
                ->setParent(FormAdminKeys::EDIT_VIEW)
        );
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
}
