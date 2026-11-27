<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\SecurityBundle\EventListener\SuluSecurityListener;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormStructureSynchronizer;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAdminSections;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateUpdater;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormListColumns;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\ConditionFieldMetadataFactory;
use Yiggle\FormWizardBundle\Form\UserInterface\Controller\Admin\WizardFormAdminController;
use Yiggle\FormWizardBundle\Mail\Application\Port\AdminMailRecipientInterface;
use Yiggle\FormWizardBundle\Mail\UserInterface\Controller\Admin\ConfirmationResendAdminController;
use Yiggle\FormWizardBundle\Mail\UserInterface\Controller\Admin\WizardTestMailController;
use Yiggle\FormWizardBundle\Processing\Application\Monitoring\ProcessingOverviewBuilder;
use Yiggle\FormWizardBundle\Processing\UserInterface\Controller\Admin\ProcessingAdminController;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardSubmissionCreator;
use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin\SubmissionFileDownloadController;
use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin\WizardSubmissionAdminController;
use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin\WizardSubmissionExportController;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Controller\TestAdminControllerFactory;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Controller\TestExportController;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Controller\TestWizardController;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Controller\UnavailableListServices;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Mail\TestAdminMailRecipient;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestAccessDeniedListener;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestSecurityChecker;
use Yiggle\FormWizardBundle\Tests\Support\Shared\RecordingDomainEventCollector;
use Yiggle\FormWizardBundle\Webhook\UserInterface\Controller\Admin\WebhookAttemptAdminController;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->public();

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

    $services->set(WizardFormAdminSections::class)
        ->autowire();

    $services->set(WizardFormListColumns::class)
        ->autowire();

    $services->set(FormStructureSynchronizer::class)
        ->autowire();

    $services->set(WizardFormAggregateUpdater::class)
        ->autowire();

    $services->set(RecordingDomainEventCollector::class)
        ->public();
    $services->alias(DomainEventCollectorInterface::class, RecordingDomainEventCollector::class);

    $services->load(
        'Yiggle\\FormWizardBundle\\Form\\Application\\Admin\\MessageHandler\\',
        '../../src/Form/Application/Admin/MessageHandler/'
    );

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
    $services->set(ProcessingOverviewBuilder::class);
    $services->set(ProcessingAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(WizardSubmissionAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(ConfirmationResendAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(WebhookAttemptAdminController::class)
        ->tag('controller.service_arguments');
};
