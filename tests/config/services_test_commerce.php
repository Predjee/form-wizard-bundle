<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Yiggle\Hive\Commerce\Application\Admin\CommerceActivityLogInterface;
use Yiggle\Hive\Commerce\Application\Payment\AsPaymentProvider;
use Yiggle\Hive\Commerce\Application\Tax\VatNumberRegistryInterface;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Activity\SuluCommerceActivityLog;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Metadata\ShopSettingsForm;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\NonEuVatCountryValuesProvider;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Overview\PaymentWarnings;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Overview\ShopSetupWarnings;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\PaymentProviderValuesProvider;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\PaymentSubmissionDetailContributor;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\SellerCountryValuesProvider;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Settings\CustomerTaxSection;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Settings\DiscountCodesSection;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Settings\InvoiceSection;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Settings\PaymentMailsSection;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Settings\PaymentSection;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Settings\PaymentTextsSection;
use Yiggle\Hive\Commerce\UserInterface\Controller\Admin\DiscountAdminController;
use Yiggle\Hive\Commerce\UserInterface\Controller\Admin\DiscountCodeAdminController;
use Yiggle\Hive\Commerce\UserInterface\Controller\Admin\DiscountCodeSeriesAdminController;
use Yiggle\Hive\Commerce\UserInterface\Controller\Admin\DiscountFormAccess;
use Yiggle\Hive\Commerce\UserInterface\Controller\Admin\InvoiceAdminController;
use Yiggle\Hive\Commerce\UserInterface\Controller\Admin\RefundAdminController;
use Yiggle\Hive\Commerce\UserInterface\Controller\Admin\ShopSettingsAdminController;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverviewWarningsInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionDetailContributorInterface;
use Yiggle\Hive\Tests\Support\Commerce\FakeVatNumberRegistry;
use Yiggle\Hive\Tests\Support\Kernel\Payment\TestPaymentProvider;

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

    $services->load(
        'Yiggle\\Hive\\Commerce\\Application\\Admin\\MessageHandler\\',
        '../../src/Commerce/Application/Admin/MessageHandler/'
    );

    $services->set(SuluCommerceActivityLog::class);
    $services->alias(CommerceActivityLogInterface::class, SuluCommerceActivityLog::class);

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
