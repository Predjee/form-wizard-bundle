<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Sulu\Bundle\SecurityBundle\EventListener\SuluSecurityListener;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Yiggle\FormWizardBundle\Application\Contract\AdminMailRecipientInterface;
use Yiggle\FormWizardBundle\Application\Export\SubmissionCsvExporter;
use Yiggle\FormWizardBundle\Application\Service\WizardSubmissionCreator;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller\DiscountCodeAdminController;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller\ProcessingAdminController;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller\SubmissionFileDownloadController;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller\WebhookAttemptAdminController;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller\WizardFormAdminController;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller\WizardSubmissionAdminController;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller\WizardSubmissionExportController;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller\WizardTestMailController;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Export\ExportFilterFactory;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Metadata\ConditionFieldMetadataFactory;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Processing\ProcessingOverviewBuilder;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Service\SubmissionDetailBuilder;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Service\WizardFormAggregateUpdater;
use Yiggle\FormWizardBundle\Tests\Controller\TestAdminControllerFactory;
use Yiggle\FormWizardBundle\Tests\Controller\TestExportController;
use Yiggle\FormWizardBundle\Tests\Controller\TestWizardController;
use Yiggle\FormWizardBundle\Tests\Controller\UnavailableListServices;
use Yiggle\FormWizardBundle\Tests\Mail\TestAdminMailRecipient;
use Yiggle\FormWizardBundle\Tests\Security\TestAccessDeniedListener;
use Yiggle\FormWizardBundle\Tests\Security\TestSecurityChecker;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->public();

    $services->set(\Yiggle\FormWizardBundle\Tests\Payment\TestPaymentProvider::class)
        ->tag('yiggle_form_wizard.payment_provider', [
            'alias' => 'test',
        ]);
    $services->set(SubmissionCsvExporter::class);

    $services->set(WizardSubmissionCreator::class);

    $services->set(TestExportController::class)
        ->tag('controller.service_arguments');

    $services->set(TestWizardController::class)
        ->tag('controller.service_arguments');

    $services->set(TestSecurityChecker::class)
        ->public();

    $services->set(TestAccessDeniedListener::class);

    $services->alias(SecurityCheckerInterface::class, TestSecurityChecker::class);

    $services->set(SuluSecurityListener::class)
        ->arg('$securityChecker', service(TestSecurityChecker::class))
        ->tag('kernel.event_subscriber');

    $services->set(UnavailableListServices::class);

    $services->set(WizardFormAggregateUpdater::class)
        ->autowire();

    $services->set(WizardFormAdminController::class)
        ->autowire()
        ->arg('$fieldDescriptorFactory', service(UnavailableListServices::class))
        ->arg('$listBuilderFactory', service(UnavailableListServices::class))
        ->arg('$restHelper', service(UnavailableListServices::class))
        ->public()
        ->tag('controller.service_arguments');

    $services->set(WizardSubmissionExportController::class)
        ->factory(TestAdminControllerFactory::createExportController(...))
        ->public()
        ->tag('controller.service_arguments');

    $services->set(TestAdminMailRecipient::class);
    $services->alias(AdminMailRecipientInterface::class, TestAdminMailRecipient::class);

    $services->set(WizardTestMailController::class)
        ->public()
        ->tag('controller.service_arguments');

    $services->set(SubmissionFileDownloadController::class)
        ->public()
        ->tag('controller.service_arguments');

    $services->set(ConditionFieldMetadataFactory::class);
    $services->set(ExportFilterFactory::class);
    $services->set(ProcessingOverviewBuilder::class);
    $services->set(ProcessingAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(SubmissionDetailBuilder::class);
    $services->set(WizardSubmissionAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(DiscountCodeAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(WebhookAttemptAdminController::class)
        ->tag('controller.service_arguments');
};
