<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Infrastructure\Sulu\Admin;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItem;
use Sulu\Bundle\AdminBundle\Admin\Navigation\NavigationItemCollection;
use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;
use Sulu\Bundle\AdminBundle\Admin\View\View;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactory;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Yiggle\Hive\Discount\Application\Admin\DiscountAdminKeys;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Admin\DiscountAdmin;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Form\Infrastructure\Sulu\Admin\FormAdmin;
use Yiggle\Hive\Notification\Application\Webhook\Admin\WebhookAdminKeys;
use Yiggle\Hive\Notification\Infrastructure\Webhook\Sulu\Admin\WebhookAdmin;
use Yiggle\Hive\Ordering\Application\Admin\OrderingAdminKeys;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Admin\OrderingAdmin;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Admin\PaymentAdmin;
use Yiggle\Hive\Processing\Application\Admin\ProcessingAdminKeys;
use Yiggle\Hive\Processing\Infrastructure\Sulu\Admin\ProcessingAdmin;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Infrastructure\Sulu\Admin\SubmissionAdmin;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestSecurityChecker;

/**
 * The Sulu admins of all contexts together, run in Sulu's order (descending priority).
 */
final class ContextAdminsTest extends TestCase
{
    public function testManageShopSettingsAndProcessingAreSubItemsOfOneMenuItem(): void
    {
        $parent = $this->navigation(new TestSecurityChecker());

        self::assertNotNull($parent);
        self::assertNull($parent->getView());
        self::assertSame(
            [FormAdminKeys::LIST_VIEW, DiscountAdminKeys::DISCOUNT_LIST_VIEW, OrderingAdminKeys::SHOP_SETTINGS_VIEW, ProcessingAdminKeys::VIEW],
            array_map(static fn (NavigationItem $child): ?string => $child->getView(), $parent->getChildren()),
        );
    }

    public function testFormTabsOfOtherContextsKeepManageFormsActive(): void
    {
        $parent = $this->navigation(new TestSecurityChecker());

        self::assertNotNull($parent);
        $childViews = $parent->getChildren()[0]->getChildViews();
        foreach ([
            FormAdminKeys::EDIT_VIEW . '.steps',
            FormAdminKeys::EDIT_VIEW . '.submissions',
            WebhookAdminKeys::INTEGRATIONS_VIEW,
            WebhookAdminKeys::LEGACY_LOG_VIEW,
            PaymentAdminKeys::PAYMENT_VIEW,
        ] as $view) {
            self::assertContains($view, $childViews);
        }
        self::assertNotContains(DiscountAdminKeys::DISCOUNT_EDIT_VIEW . '.details', $childViews);
    }

    public function testDiscountCodesAreAMenuItemThatStaysActiveOnCodesAndSeries(): void
    {
        $parent = $this->navigation(new TestSecurityChecker());

        self::assertNotNull($parent);
        $codes = $parent->getChildren()[1];
        self::assertSame(DiscountAdminKeys::NAVIGATION_DISCOUNT_CODES, $codes->getName());
        self::assertSame(DiscountAdminKeys::DISCOUNT_LIST_VIEW, $codes->getView());
        foreach ([DiscountAdminKeys::DISCOUNT_EDIT_VIEW . '.details', DiscountAdminKeys::SERIES_EDIT_VIEW . '.codes'] as $view) {
            self::assertContains($view, $codes->getChildViews());
        }

        $views = $this->views();
        self::assertNull($views[DiscountAdminKeys::DISCOUNT_LIST_VIEW]->getParent());
        self::assertNull($views[FormAdminKeys::LIST_VIEW]->getParent());
        self::assertSame(DiscountAdminKeys::DISCOUNT_LIST_VIEW, $views[DiscountAdminKeys::LEGACY_DISCOUNT_LIST_VIEW]->getOption('view'));
        self::assertSame(FormAdminKeys::LIST_VIEW, $views[FormAdminKeys::ROOT_VIEW]->getOption('view'));
    }

    public function testDiscountCodesAreHiddenFromTheMenuWithoutThePaymentPermission(): void
    {
        $parent = $this->navigation($this->denying(PaymentAdminKeys::SECURITY_CONTEXT));

        self::assertNotNull($parent);
        self::assertNotContains(
            DiscountAdminKeys::DISCOUNT_LIST_VIEW,
            array_map(static fn (NavigationItem $child): ?string => $child->getView(), $parent->getChildren()),
        );
    }

    public function testProcessingIsHiddenWithoutItsPermission(): void
    {
        $parent = $this->navigation($this->denying(ProcessingAdminKeys::SECURITY_CONTEXT));

        self::assertNotNull($parent);
        self::assertSame(
            [FormAdminKeys::LIST_VIEW, DiscountAdminKeys::DISCOUNT_LIST_VIEW, OrderingAdminKeys::SHOP_SETTINGS_VIEW],
            array_map(static fn (NavigationItem $child): ?string => $child->getView(), $parent->getChildren()),
        );
    }

    public function testShopSettingsAreHiddenWithoutTheirPermission(): void
    {
        $parent = $this->navigation($this->denying(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT));

        self::assertNotNull($parent);
        self::assertNotContains(
            OrderingAdminKeys::SHOP_SETTINGS_VIEW,
            array_map(static fn (NavigationItem $child): ?string => $child->getView(), $parent->getChildren()),
        );
    }

    public function testShopSettingsAreASettingsDocumentThatOnlySavesWithEdit(): void
    {
        $details = OrderingAdminKeys::SHOP_SETTINGS_VIEW . '.details';

        self::assertSame(FormAdminKeys::SETTINGS_DOCUMENT_VIEW_TYPE, $this->views()[$details]->getType());
        self::assertSame(['sulu_admin.save'], $this->toolbarActions($this->views()[$details]));
        self::assertSame([], $this->toolbarActions($this->views($this->denying(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, PermissionTypes::EDIT))[$details]));
    }

    public function testDiscountDetailsAreSettingsDocumentsAndAddViewsOpenTheEditView(): void
    {
        $views = $this->views();

        foreach ([
            DiscountAdminKeys::DISCOUNT_ADD_VIEW => DiscountAdminKeys::DISCOUNT_EDIT_VIEW,
            DiscountAdminKeys::SERIES_ADD_VIEW => DiscountAdminKeys::SERIES_EDIT_VIEW,
        ] as $add => $edit) {
            self::assertSame(FormAdminKeys::SETTINGS_DOCUMENT_VIEW_TYPE, $views[$add . '.details']->getType());
            self::assertSame($edit, $views[$add . '.details']->getOption('editView'));
            self::assertSame(FormAdminKeys::SETTINGS_DOCUMENT_VIEW_TYPE, $views[$edit . '.details']->getType());
        }
        self::assertSame(
            ['sulu_admin.save', 'sulu_admin.delete', DiscountAdminKeys::DOWNLOAD_CODES_ACTION],
            $this->toolbarActions($views[DiscountAdminKeys::SERIES_EDIT_VIEW . '.details']),
        );
        self::assertSame(FormAdminKeys::SETTINGS_DOCUMENT_VIEW_TYPE, $views[DiscountAdminKeys::SERIES_CODE_EDIT_VIEW . '.details']->getType());
    }

    public function testShopSettingsDoNotNeedThePaymentPermission(): void
    {
        $parent = $this->navigation($this->denying(PaymentAdminKeys::SECURITY_CONTEXT));

        self::assertNotNull($parent);
        self::assertContains(
            OrderingAdminKeys::SHOP_SETTINGS_VIEW,
            array_map(static fn (NavigationItem $child): ?string => $child->getView(), $parent->getChildren()),
        );
    }

    public function testProcessingStaysWithoutTheFormPermission(): void
    {
        $parent = $this->navigation($this->denying(FormAdminPermissions::SECURITY_CONTEXT));

        self::assertNotNull($parent);
        self::assertSame(
            [ProcessingAdminKeys::VIEW],
            array_map(static fn (NavigationItem $child): ?string => $child->getView(), $parent->getChildren()),
        );
    }

    public function testAnExistingFormOpensOnTheOverviewAndTabsFollowTheWork(): void
    {
        $views = $this->views();

        self::assertSame([
            FormAdminKeys::OVERVIEW_VIEW,
            FormAdminKeys::EDIT_VIEW . '.steps',
            FormAdminKeys::EDIT_VIEW . '.details',
            FormAdminKeys::EDIT_VIEW . '.email',
            PaymentAdminKeys::PAYMENT_VIEW,
            FormAdminKeys::EDIT_VIEW . '.submissions',
            FormAdminKeys::EDIT_VIEW . '.permissions',
        ], $this->tabsInSuluOrder($views, FormAdminKeys::EDIT_VIEW));
        self::assertSame('yiggle_hive.form.tabs.settings', $views[FormAdminKeys::EDIT_VIEW . '.details']->getOption('tabTitle'));
        self::assertSame('hive_form_settings', $views[FormAdminKeys::EDIT_VIEW . '.details']->getOption('formKey'));
        self::assertSame(FormAdminKeys::SETTINGS_DOCUMENT_VIEW_TYPE, $views[FormAdminKeys::EDIT_VIEW . '.details']->getType());
        self::assertSame('/details', $views[FormAdminKeys::EDIT_VIEW . '.details']->getPath());
        self::assertSame(FormAdminKeys::SETTINGS_DOCUMENT_VIEW_TYPE, $views[FormAdminKeys::EDIT_VIEW . '.email']->getType());
        self::assertSame(['id'], $views[FormAdminKeys::EDIT_VIEW . '.email']->getOption('routerAttributesToFormMetadata'));
    }

    public function testThePermissionsTabNeedsTheSecurityPermissionOnForms(): void
    {
        $views = $this->views($this->denying(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::SECURITY));

        self::assertArrayNotHasKey(FormAdminKeys::EDIT_VIEW . '.permissions', $views);
    }

    public function testTheOldIntegrationsAndLogAddressesForwardToTheSettingsTab(): void
    {
        $views = $this->views();

        foreach ([
            WebhookAdminKeys::INTEGRATIONS_VIEW => '/forms/:id/integrations',
            WebhookAdminKeys::LEGACY_LOG_VIEW => '/forms/:id/webhook-log',
        ] as $view => $path) {
            $redirect = $views[$view];
            self::assertSame($path, $redirect->getPath());
            self::assertSame('yiggle_hive.redirect', $redirect->getType());
            self::assertSame(FormAdminKeys::SETTINGS_VIEW, $redirect->getOption('view'));
            self::assertNull($redirect->getParent());
        }
    }

    public function testTheOldAddressesForwardWithoutIntegrationsView(): void
    {
        self::assertArrayHasKey(WebhookAdminKeys::INTEGRATIONS_VIEW, $this->views($this->denying(WebhookAdminKeys::SECURITY_CONTEXT)));
    }

    public function testThePaymentTabEditsTheFormResourceThroughItsOwnMetadata(): void
    {
        $payment = $this->views()[PaymentAdminKeys::PAYMENT_VIEW];

        self::assertSame(FormAdminKeys::RESOURCE_KEY, $payment->getOption('resourceKey'));
        self::assertSame('hive_form_payment', $payment->getOption('formKey'));
        self::assertSame('yiggle_hive.commerce.tabs.payment', $payment->getOption('tabTitle'));
        self::assertSame(FormAdminKeys::SETTINGS_DOCUMENT_VIEW_TYPE, $payment->getType());
    }

    public function testPaymentIsHiddenWithoutItsViewPermission(): void
    {
        $views = $this->views($this->denying(PaymentAdminKeys::SECURITY_CONTEXT));
        self::assertArrayNotHasKey(PaymentAdminKeys::PAYMENT_VIEW, $views);
        self::assertArrayNotHasKey(DiscountAdminKeys::DISCOUNT_LIST_VIEW, $views);
    }

    public function testWithoutPaymentEditTheCodesAreReadOnly(): void
    {
        $views = $this->views($this->denying(PaymentAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT));
        self::assertArrayNotHasKey(PaymentAdminKeys::PAYMENT_VIEW, $views);
        self::assertSame([], $this->toolbarActions($views[DiscountAdminKeys::DISCOUNT_LIST_VIEW]));
        self::assertSame([], $this->toolbarActions($views[DiscountAdminKeys::DISCOUNT_EDIT_VIEW . '.details']));
    }

    public function testTheInboxOffersOnlyWhatThePermissionsAllow(): void
    {
        $inbox = FormAdminKeys::EDIT_VIEW . '.submissions';

        $view = $this->views()[$inbox];
        self::assertSame('yiggle_hive.inbox', $view->getType());
        self::assertTrue($view->getOption('exportable'));
        self::assertTrue($view->getOption('editable'));
        self::assertTrue($view->getOption('deletable'));

        self::assertFalse($this->views($this->denying(SubmissionAdminKeys::EXPORT_SECURITY_CONTEXT))[$inbox]->getOption('exportable'));
        self::assertFalse($this->views($this->denying(SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::DELETE))[$inbox]->getOption('deletable'));
        self::assertNotContains('yiggle_hive.export', $this->toolbarActions($this->views()[FormAdminKeys::EDIT_VIEW . '.details']));
    }

    public function testAViewOnlyEditorIsOfferedNoActionThatWouldFail(): void
    {
        $views = $this->views($this->denying(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::EDIT));

        self::assertSame(['sulu_admin.delete', 'yiggle_hive.form_preview'], $this->toolbarActions($views[FormAdminKeys::EDIT_VIEW . '.details']));
        self::assertSame(['yiggle_hive.form_preview'], $this->toolbarActions($views[FormAdminKeys::EDIT_VIEW . '.steps']));
        self::assertNotContains('sulu_admin.save', $this->toolbarActions($views[FormAdminKeys::EDIT_VIEW . '.email']));

        $views = $this->views($this->denying(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::ADD));
        self::assertSame(['sulu_admin.delete'], $this->toolbarActions($views[FormAdminKeys::LIST_VIEW]));
        self::assertNotContains('yiggle_hive.test_mail', $this->toolbarActions($views[FormAdminKeys::EDIT_VIEW . '.email']));
    }

    public function testThePaymentTabNeedsTheEditPermission(): void
    {
        $security = $this->createStub(SecurityCheckerInterface::class);
        $security->method('hasPermission')->willReturnCallback(
            static fn (mixed $subject, string $permission): bool => $permission !== PermissionTypes::EDIT,
        );

        $views = $this->views($security);

        self::assertArrayHasKey(DiscountAdminKeys::DISCOUNT_LIST_VIEW, $views);
        self::assertArrayNotHasKey(PaymentAdminKeys::PAYMENT_VIEW, $views);
    }

    public function testANewFormAsksOnlyForTheTitleAndThenOpensTheEditView(): void
    {
        $add = $this->views()[FormAdminKeys::ADD_VIEW . '.details'];

        self::assertSame(FormAdminKeys::FORM_ADD, $add->getOption('formKey'));
        self::assertSame(FormAdminKeys::EDIT_VIEW, $add->getOption('editView'));
    }

    public function testSecurityContextsAreMergedInTheirFormerOrder(): void
    {
        $contexts = [];
        foreach ($this->admins($this->createStub(SecurityCheckerInterface::class)) as $admin) {
            $contexts = array_merge_recursive($contexts, $admin->getSecurityContexts());
        }

        self::assertSame([
            FormAdminPermissions::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::ADD, PermissionTypes::EDIT, PermissionTypes::DELETE, PermissionTypes::SECURITY],
            SubmissionAdminKeys::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT, PermissionTypes::DELETE],
            SubmissionAdminKeys::EXPORT_SECURITY_CONTEXT => [PermissionTypes::VIEW],
            WebhookAdminKeys::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
            PaymentAdminKeys::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
            OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT],
            ProcessingAdminKeys::SECURITY_CONTEXT => [PermissionTypes::VIEW, PermissionTypes::EDIT, PermissionTypes::DELETE],
        ], $contexts['Sulu']['Yiggle Hive']);
    }

    private function navigation(SecurityCheckerInterface $security): ?NavigationItem
    {
        $collection = new NavigationItemCollection();
        foreach ($this->admins($security) as $admin) {
            $admin->configureNavigationItems($collection);
        }

        return $collection->has(FormAdminKeys::NAVIGATION_ITEM) ? $collection->get(FormAdminKeys::NAVIGATION_ITEM) : null;
    }

    /**
     * @return list<Admin>
     */
    private function admins(SecurityCheckerInterface $security, ?ViewBuilderFactoryInterface $views = null): array
    {
        $views ??= $this->createStub(ViewBuilderFactoryInterface::class);
        $admins = [
            new ProcessingAdmin($views, $security),
            new PaymentAdmin($views, $security),
            new DiscountAdmin($views, $security),
            new OrderingAdmin($views, $security),
            new WebhookAdmin($views, $security),
            new SubmissionAdmin($views, $security),
            new FormAdmin($views, $security),
        ];
        usort($admins, static fn (Admin $a, Admin $b): int => $b::getPriority() <=> $a::getPriority());

        return $admins;
    }

    /**
     * @return array<string, View>
     */
    private function views(?SecurityCheckerInterface $security = null): array
    {
        $collection = new ViewCollection();
        foreach ($this->admins($security ?? new TestSecurityChecker(), new ViewBuilderFactory()) as $admin) {
            $admin->configureViews($collection);
        }

        $views = [];
        foreach ($collection->all() as $builder) {
            $view = $builder->getView();
            $views[$view->getName()] = $view;
        }

        return $views;
    }

    /**
     * Sulu's ResourceTabs: children sorted by tabOrder (missing = 0), stable for equal values; the first one opens.
     *
     * @param array<string, View> $views
     *
     * @return list<string>
     */
    private function tabsInSuluOrder(array $views, string $parent): array
    {
        $children = array_values(array_filter($views, static fn (View $view): bool => $view->getParent() === $parent));
        usort($children, static function (View $a, View $b): int {
            $order = static fn (View $view): int => \is_int($view->getOption('tabOrder')) ? $view->getOption('tabOrder') : 0;

            return $order($a) <=> $order($b);
        });

        return array_map(static fn (View $view): string => $view->getName(), $children);
    }

    /**
     * @return list<string>
     */
    private function toolbarActions(View $view): array
    {
        $actions = $view->getOption('toolbarActions');

        return array_map(
            static fn (ToolbarAction $action): string => $action->getType(),
            \is_array($actions) ? array_values($actions) : [],
        );
    }

    private function denying(string $context, string $denied = PermissionTypes::VIEW): SecurityCheckerInterface
    {
        $security = new TestSecurityChecker();
        $security->deny($context, $denied);

        return $security;
    }
}
