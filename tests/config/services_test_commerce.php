<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Yiggle\Hive\Discount\Application\Admin\DiscountActivityLogInterface;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Activity\SuluDiscountActivityLog;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Settings\DiscountCodesSection;
use Yiggle\Hive\Discount\UserInterface\Controller\Admin\DiscountAdminController;
use Yiggle\Hive\Discount\UserInterface\Controller\Admin\DiscountCodeAdminController;
use Yiggle\Hive\Discount\UserInterface\Controller\Admin\DiscountCodeSeriesAdminController;
use Yiggle\Hive\Discount\UserInterface\Controller\Admin\DiscountFormAccess;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverviewWarningsInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivityLogInterface;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Activity\SuluOrderingActivityLog;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Inbox\ExtraPaymentAccess;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Inbox\ExtraPaymentDetailContributor;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Metadata\ShopSettingsForm;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Overview\ShopSetupWarnings;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Settings\InvoiceSection;
use Yiggle\Hive\Ordering\UserInterface\Controller\Admin\ExtraPaymentAdminController;
use Yiggle\Hive\Ordering\UserInterface\Controller\Admin\InvoiceAdminController;
use Yiggle\Hive\Ordering\UserInterface\Controller\Admin\OfflinePaymentAdminController;
use Yiggle\Hive\Ordering\UserInterface\Controller\Admin\RefundAdminController;
use Yiggle\Hive\Ordering\UserInterface\Controller\Admin\ShopSettingsAdminController;
use Yiggle\Hive\Payment\Application\AsPaymentProvider;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Overview\PaymentWarnings;
use Yiggle\Hive\Payment\Infrastructure\Sulu\PaymentProviderValuesProvider;
use Yiggle\Hive\Payment\Infrastructure\Sulu\PaymentSubmissionDetailContributor;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Settings\PaymentMailsSection;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Settings\PaymentSection;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Settings\PaymentTextsSection;
use Yiggle\Hive\Submission\Application\Admin\SubmissionDetailContributorInterface;
use Yiggle\Hive\Tax\Application\Regime\EuVat\VatNumberRegistryInterface;
use Yiggle\Hive\Tax\Infrastructure\Sulu\NonEuVatCountryValuesProvider;
use Yiggle\Hive\Tax\Infrastructure\Sulu\SellerCountryValuesProvider;
use Yiggle\Hive\Tax\Infrastructure\Sulu\Settings\CustomerTaxSection;
use Yiggle\Hive\Tests\Support\Kernel\Payment\TestPaymentProvider;
use Yiggle\Hive\Tests\Support\Tax\FakeVatNumberRegistry;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->public();

    $services->set(TestPaymentProvider::class)
        ->tag(AsPaymentProvider::TAG, [
            'alias' => 'test',
        ]);

    // Tests never call the real EU VAT register.
    $services->set(FakeVatNumberRegistry::class);
    $services->alias(VatNumberRegistryInterface::class, FakeVatNumberRegistry::class)->public();

    // The test kernel runs with enable_sulu off, so nothing loads the Sulu settings sections.
    $services->set(PaymentSection::class)
        ->tag(FormSettingsSectionInterface::TAG);
    $services->set(CustomerTaxSection::class)
        ->tag(FormSettingsSectionInterface::TAG);
    $services->set(InvoiceSection::class)
        ->tag(FormSettingsSectionInterface::TAG);
    $services->set(PaymentWarnings::class)
        ->tag(FormOverviewWarningsInterface::TAG);
    $services->set(ShopSetupWarnings::class)
        ->tag(FormOverviewWarningsInterface::TAG);
    $services->set(DiscountCodesSection::class)
        ->tag(FormSettingsSectionInterface::TAG);
    $services->set(PaymentTextsSection::class)
        ->tag(FormSettingsSectionInterface::TAG);
    $services->set(PaymentMailsSection::class)
        ->tag(FormSettingsSectionInterface::TAG);
    $services->set(PaymentSubmissionDetailContributor::class)
        ->tag(SubmissionDetailContributorInterface::TAG);
    $services->set(ExtraPaymentAccess::class);
    $services->set(ExtraPaymentDetailContributor::class)
        ->tag(SubmissionDetailContributorInterface::TAG);

    foreach (['Discount', 'Tax', 'Ordering'] as $context) {
        $services->load(
            'Yiggle\\Hive\\' . $context . '\\Application\\Admin\\MessageHandler\\',
            '../../src/' . $context . '/Application/Admin/MessageHandler/'
        );
    }

    $services->set(SuluOrderingActivityLog::class);
    $services->alias(OrderingActivityLogInterface::class, SuluOrderingActivityLog::class);
    $services->set(SuluDiscountActivityLog::class);
    $services->alias(DiscountActivityLogInterface::class, SuluDiscountActivityLog::class);

    $services->set(DiscountFormAccess::class);
    $services->set(DiscountAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(DiscountCodeAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(DiscountCodeSeriesAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(ShopSettingsAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(InvoiceAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(RefundAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(OfflinePaymentAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(ExtraPaymentAdminController::class)
        ->tag('controller.service_arguments');

    $services->set(ShopSettingsForm::class)
        ->tag(AdminFormInterface::TAG);
    $services->set(SellerCountryValuesProvider::class)
        ->autowire()
        ->public();
    $services->set(NonEuVatCountryValuesProvider::class)
        ->autowire()
        ->public();
    $services->set(PaymentProviderValuesProvider::class)
        ->autowire()
        ->public();
};
