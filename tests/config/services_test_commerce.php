<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivityLogInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\AsPaymentProvider;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\VatNumberRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Activity\SuluCommerceActivityLog;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Overview\PaymentWarnings;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Overview\ShopSetupWarnings;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\PaymentSubmissionDetailContributor;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\CustomerTaxSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\DiscountCodesSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\InvoiceSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentMailsSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentTextsSection;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Admin\DiscountCodeAdminController;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Admin\DiscountCodeSeriesAdminController;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Admin\DiscountFormAccess;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Admin\InvoiceAdminController;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Admin\RefundAdminController;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Admin\ShopSettingsAdminController;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormOverviewWarningsInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailContributorInterface;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\FakeVatNumberRegistry;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Payment\TestPaymentProvider;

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
        'Yiggle\\FormWizardBundle\\Commerce\\Application\\Admin\\MessageHandler\\',
        '../../src/Commerce/Application/Admin/MessageHandler/'
    );

    $services->set(SuluCommerceActivityLog::class);
    $services->alias(CommerceActivityLogInterface::class, SuluCommerceActivityLog::class);

    $services->set(DiscountFormAccess::class);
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
};
