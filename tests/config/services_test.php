<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\SecurityBundle\EventListener\SuluSecurityListener;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManager;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Sulu\Bundle\TrashBundle\Domain\Repository\TrashItemRepositoryInterface;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Yiggle\FormWizardBundle\Form\Application\Admin\AdminConditionParser;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAccessInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormActivityLogInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormPageCacheInvalidatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormReferencesInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormStructureSynchronizer;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormTrashInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormOverview;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormOverviewBlockInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormOverviewWarningsInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormWarnings;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsAccessInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Form\Application\Admin\StepFieldRemoverInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateUpdater;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormListColumns;
use Yiggle\FormWizardBundle\Form\Infrastructure\Doctrine\DoctrineStepFieldRemover;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity\SuluFormActivityLog;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Cache\SuluFormPageCacheInvalidator;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\ConditionFieldMetadataFactory;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Reference\WizardFormReferences;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormAdvancedSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormAfterSendingSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormGeneralSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormPrivacySection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormRegisteringSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\SuluFormSettingsAccess;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Trash\SuluFormTrash;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Trash\WizardFormTrashItemHandler;
use Yiggle\FormWizardBundle\Form\UserInterface\Controller\Admin\FormOverviewAdminController;
use Yiggle\FormWizardBundle\Form\UserInterface\Controller\Admin\WizardFormAdminController;
use Yiggle\FormWizardBundle\Mail\Application\Port\AdminMailRecipientInterface;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\AdminMailSection;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\CustomerMailSection;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\MailBrandingSection;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\MailSenderSection;
use Yiggle\FormWizardBundle\Mail\UserInterface\Controller\Admin\ConfirmationResendAdminController;
use Yiggle\FormWizardBundle\Mail\UserInterface\Controller\Admin\WizardTestMailController;
use Yiggle\FormWizardBundle\Processing\Application\Admin\ProcessingActivityLogInterface;
use Yiggle\FormWizardBundle\Processing\Application\Monitoring\ProcessingOverviewBuilder;
use Yiggle\FormWizardBundle\Processing\Infrastructure\Sulu\Activity\SuluProcessingActivityLog;
use Yiggle\FormWizardBundle\Processing\UserInterface\Controller\Admin\ProcessingAdminController;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionActivityLogInterface;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardSubmissionCreator;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Activity\SuluSubmissionActivityLog;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Overview\CapacityWarnings;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Overview\LatestSubmissionsBlock;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Overview\RegistrationsBlock;
use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin\FieldUsageAdminController;
use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin\FormPreviewLinkController;
use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin\OptionPlacesAdminController;
use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin\SubmissionFileDownloadController;
use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin\WizardSubmissionAdminController;
use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin\WizardSubmissionExportController;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\RatingFieldTypeHandler;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\WorkshopCartLineSource;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\WorkshopFormKind;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\WorkshopOptionSource;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Controller\TestCachedPageController;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Controller\TestExportController;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Controller\TestWizardController;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Controller\UnavailableListServices;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Mail\TestAdminMailRecipient;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestAccessDeniedListener;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestFormAccess;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestSecurityChecker;
use Yiggle\FormWizardBundle\Tests\Support\Shared\InMemoryTrashItemRepository;
use Yiggle\FormWizardBundle\Tests\Support\Shared\QueryCounter;
use Yiggle\FormWizardBundle\Tests\Support\Shared\RecordingCacheManager;
use Yiggle\FormWizardBundle\Tests\Support\Shared\RecordingDomainEventCollector;
use Yiggle\FormWizardBundle\Tests\Support\Submission\RecordingAvailability;
use Yiggle\FormWizardBundle\Webhook\Application\Delivery\WebhookSender;
use Yiggle\FormWizardBundle\Webhook\Infrastructure\Sulu\Settings\WebhooksSection;
use Yiggle\FormWizardBundle\Webhook\UserInterface\Controller\Admin\WebhookIntegrationsAdminController;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->public();

    $services->set(SubmissionCsvExporter::class);

    $services->set(QueryCounter::class)
        ->tag('doctrine.middleware');

    $services->set(WizardSubmissionCreator::class);

    $services->set(TestExportController::class)
        ->tag('controller.service_arguments');

    $services->set(TestWizardController::class)
        ->tag('controller.service_arguments');
    $services->set(TestCachedPageController::class)
        ->tag('controller.service_arguments');

    $services->set(TestSecurityChecker::class)
        ->public();

    $services->set(TestAccessDeniedListener::class);

    $services->alias(SecurityCheckerInterface::class, TestSecurityChecker::class);
    $services->set(TestFormAccess::class);
    $services->alias(FormAccessInterface::class, TestFormAccess::class);

    $services->set(SuluSecurityListener::class)
        ->arg('$securityChecker', service(TestSecurityChecker::class))
        ->tag('kernel.event_subscriber');

    $services->set(UnavailableListServices::class);

    $services->set(RatingFieldTypeHandler::class);
    $services->set(WorkshopFormKind::class);
    $services->set(WorkshopOptionSource::class);
    $services->set(WorkshopCartLineSource::class)->public();
    $services->set('test.workshop_availability', RecordingAvailability::class)
        ->args([WorkshopOptionSource::ITEM_PREFIX])
        ->public();

    // The settings sections a Sulu host gets (ADR 016); the test kernel runs without enable_sulu.
    foreach ([
        FormGeneralSection::class, FormRegisteringSection::class, FormAfterSendingSection::class, FormPrivacySection::class,
        FormAdvancedSection::class, WebhooksSection::class, MailSenderSection::class, MailBrandingSection::class,
        AdminMailSection::class, CustomerMailSection::class,
    ] as $section) {
        $services->set($section)->tag(FormSettingsSectionInterface::TAG);
    }

    $services->set(AdminConditionParser::class);

    $services->set(SuluFormSettingsAccess::class)
        ->autowire();
    $services->alias(FormSettingsAccessInterface::class, SuluFormSettingsAccess::class);
    $services->set(FormSettingsSections::class)
        ->autowire();
    // The overview contributions, tagged by hand: the test kernel runs without Sulu's admin registration.
    $services->set(FormOverview::class);
    $services->set(FormWarnings::class)
        ->tag(FormOverviewWarningsInterface::TAG);
    $services->set(CapacityWarnings::class)
        ->tag(FormOverviewWarningsInterface::TAG);
    $services->set(RegistrationsBlock::class)
        ->tag(FormOverviewBlockInterface::TAG);
    $services->set(LatestSubmissionsBlock::class)
        ->tag(FormOverviewBlockInterface::TAG);
    $services->set(FormOverviewAdminController::class)
        ->tag('controller.service_arguments');

    $services->set(WizardFormListColumns::class)
        ->autowire();

    $services->set(FormStructureSynchronizer::class)
        ->autowire();

    $services->set(WizardFormAggregateUpdater::class)
        ->autowire();

    $services->set(RecordingDomainEventCollector::class)
        ->public();
    $services->alias(DomainEventCollectorInterface::class, RecordingDomainEventCollector::class);

    // Sulu's own TrashManager over an in-memory trash item repository; the handler is what a Sulu host gets (ADR 004).
    $services->set(InMemoryTrashItemRepository::class);
    $services->alias(TrashItemRepositoryInterface::class, InMemoryTrashItemRepository::class);
    $services->set(WizardFormTrashItemHandler::class);
    $handlers = service_locator([
        WizardFormTrashItemHandler::getResourceKey() => service(WizardFormTrashItemHandler::class),
    ]);
    $services->set(TrashManager::class)
        ->args([service(TrashItemRepositoryInterface::class), service(DomainEventCollectorInterface::class), $handlers, $handlers, $handlers]);
    $services->alias(TrashManagerInterface::class, TrashManager::class);

    // The admin ports on the same Sulu services as in a host (config/services/form.php).
    $services->set(SuluFormActivityLog::class);
    $services->alias(FormActivityLogInterface::class, SuluFormActivityLog::class);
    $services->set(RecordingCacheManager::class)->public();
    $services->set(SuluFormPageCacheInvalidator::class)
        ->arg('$cacheManager', service(RecordingCacheManager::class));
    $services->alias(FormPageCacheInvalidatorInterface::class, SuluFormPageCacheInvalidator::class);
    $services->set(SuluFormTrash::class);
    $services->alias(FormTrashInterface::class, SuluFormTrash::class);
    $services->set(WizardFormReferences::class);
    $services->alias(FormReferencesInterface::class, WizardFormReferences::class);
    $services->alias(StepFieldRemoverInterface::class, DoctrineStepFieldRemover::class);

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
        ->autowire()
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
    $services->set(SuluProcessingActivityLog::class);
    $services->alias(ProcessingActivityLogInterface::class, SuluProcessingActivityLog::class);
    $services->set(ProcessingAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(WizardSubmissionAdminController::class)
        ->tag('controller.service_arguments');
    $services->load(
        'Yiggle\\FormWizardBundle\\Submission\\Application\\Admin\\MessageHandler\\',
        '../../src/Submission/Application/Admin/MessageHandler/'
    );
    $services->set(SuluSubmissionActivityLog::class);
    $services->alias(SubmissionActivityLogInterface::class, SuluSubmissionActivityLog::class);
    $services->set(FieldUsageAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(OptionPlacesAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(FormPreviewLinkController::class)
        ->tag('controller.service_arguments');
    $services->set(ConfirmationResendAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(WebhookIntegrationsAdminController::class)
        ->tag('controller.service_arguments');
    $services->load(
        'Yiggle\\FormWizardBundle\\Webhook\\Application\\Admin\\MessageHandler\\',
        '../../src/Webhook/Application/Admin/MessageHandler/'
    );

    // Webhook posts never leave the test process; tests queue the receiver's answers on this client.
    $services->set('yiggle_form_wizard.test.webhook_http_client', MockHttpClient::class)
        ->public();
    $services->set(WebhookSender::class)
        ->arg('$httpClient', service('yiggle_form_wizard.test.webhook_http_client'));
};
