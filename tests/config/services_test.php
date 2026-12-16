<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\AdminBundle\ExpressionLanguage\ContainerExpressionLanguageProvider;
use Sulu\Bundle\SecurityBundle\EventListener\SuluSecurityListener;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManager;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Sulu\Bundle\TrashBundle\Domain\Repository\TrashItemRepositoryInterface;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\HttpClient\MockHttpClient;
use Yiggle\Hive\Form\Application\Admin\AdminConditionParser;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Application\Admin\FormActivityLogInterface;
use Yiggle\Hive\Form\Application\Admin\FormAggregateUpdater;
use Yiggle\Hive\Form\Application\Admin\FormListColumns;
use Yiggle\Hive\Form\Application\Admin\FormPageCacheInvalidatorInterface;
use Yiggle\Hive\Form\Application\Admin\FormReferencesInterface;
use Yiggle\Hive\Form\Application\Admin\FormStructureRules;
use Yiggle\Hive\Form\Application\Admin\FormStructureSynchronizer;
use Yiggle\Hive\Form\Application\Admin\FormTrashInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverview;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverviewBlockInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverviewWarningsInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\FormWarnings;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsAccessInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSchema;
use Yiggle\Hive\Form\Application\Admin\StepFieldRemoverInterface;
use Yiggle\Hive\Form\Infrastructure\Doctrine\DoctrineStepFieldRemover;
use Yiggle\Hive\Form\Infrastructure\Sulu\Activity\SuluFormActivityLog;
use Yiggle\Hive\Form\Infrastructure\Sulu\Admin\FormLocaleValuesProvider;
use Yiggle\Hive\Form\Infrastructure\Sulu\Admin\PlaceUnitValuesProvider;
use Yiggle\Hive\Form\Infrastructure\Sulu\Admin\RenderVariantProviderValuesProvider;
use Yiggle\Hive\Form\Infrastructure\Sulu\Cache\SuluFormPageCacheInvalidator;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\ConditionFieldMetadataFactory;
use Yiggle\Hive\Form\Infrastructure\Sulu\Reference\FormReferences;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormAdvancedSection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormAfterSendingSection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormGeneralSection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormPrivacySection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormRegisteringSection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\SuluFormSettingsAccess;
use Yiggle\Hive\Form\Infrastructure\Sulu\Trash\FormTrashItemHandler;
use Yiggle\Hive\Form\Infrastructure\Sulu\Trash\SuluFormTrash;
use Yiggle\Hive\Form\UserInterface\Admin\List\FormList;
use Yiggle\Hive\Form\UserInterface\Controller\Admin\FormAdminController;
use Yiggle\Hive\Form\UserInterface\Controller\Admin\FormOverviewAdminController;
use Yiggle\Hive\Form\UserInterface\Controller\Admin\SettingsSchemaAdminController;
use Yiggle\Hive\Notification\Application\Mail\Port\AdminMailRecipientInterface;
use Yiggle\Hive\Notification\Application\Webhook\Delivery\WebhookSender;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Admin\EmailFieldProvider;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\AdminMailSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\CancellationMailSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\CustomerMailSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\MailBrandingSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\MailSenderSection;
use Yiggle\Hive\Notification\Infrastructure\Webhook\Sulu\Settings\WebhooksSection;
use Yiggle\Hive\Notification\UserInterface\Mail\Controller\Admin\ConfirmationResendAdminController;
use Yiggle\Hive\Notification\UserInterface\Mail\Controller\Admin\TestMailController;
use Yiggle\Hive\Notification\UserInterface\Webhook\Controller\Admin\WebhookIntegrationsAdminController;
use Yiggle\Hive\Processing\Application\Admin\ProcessingActivityLogInterface;
use Yiggle\Hive\Processing\Application\Monitoring\ProcessingOverviewBuilder;
use Yiggle\Hive\Processing\Infrastructure\Sulu\Activity\SuluProcessingActivityLog;
use Yiggle\Hive\Processing\UserInterface\Controller\Admin\ProcessingAdminController;
use Yiggle\Hive\Submission\Application\Admin\SubmissionActivityLogInterface;
use Yiggle\Hive\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\Hive\Submission\Application\Flow\SubmissionCreator;
use Yiggle\Hive\Submission\Infrastructure\Sulu\Activity\SuluSubmissionActivityLog;
use Yiggle\Hive\Submission\Infrastructure\Sulu\Overview\CapacityWarnings;
use Yiggle\Hive\Submission\Infrastructure\Sulu\Overview\LatestSubmissionsBlock;
use Yiggle\Hive\Submission\Infrastructure\Sulu\Overview\RegistrationsBlock;
use Yiggle\Hive\Submission\Infrastructure\Sulu\Settings\FollowUpSection;
use Yiggle\Hive\Submission\UserInterface\Controller\Admin\CancelSubmissionAdminController;
use Yiggle\Hive\Submission\UserInterface\Controller\Admin\FieldUsageAdminController;
use Yiggle\Hive\Submission\UserInterface\Controller\Admin\FormPreviewLinkController;
use Yiggle\Hive\Submission\UserInterface\Controller\Admin\InboxFilterController;
use Yiggle\Hive\Submission\UserInterface\Controller\Admin\OptionPlacesAdminController;
use Yiggle\Hive\Submission\UserInterface\Controller\Admin\SubmissionAdminController;
use Yiggle\Hive\Submission\UserInterface\Controller\Admin\SubmissionExportController;
use Yiggle\Hive\Submission\UserInterface\Controller\Admin\SubmissionFileDownloadController;
use Yiggle\Hive\Tests\Fixtures\Extension\RatingFieldTypeHandler;
use Yiggle\Hive\Tests\Fixtures\Extension\WorkshopCartLineSource;
use Yiggle\Hive\Tests\Fixtures\Extension\WorkshopFormKind;
use Yiggle\Hive\Tests\Fixtures\Extension\WorkshopOptionSource;
use Yiggle\Hive\Tests\Support\Kernel\Admin\StaticValuesProvider;
use Yiggle\Hive\Tests\Support\Kernel\Controller\TestCachedPageController;
use Yiggle\Hive\Tests\Support\Kernel\Controller\TestFlowController;
use Yiggle\Hive\Tests\Support\Kernel\Controller\UnavailableListServices;
use Yiggle\Hive\Tests\Support\Kernel\Notification\TestAdminMailRecipient;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestAccessDeniedListener;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestFormAccess;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestSecurityChecker;
use Yiggle\Hive\Tests\Support\Shared\InMemoryTrashItemRepository;
use Yiggle\Hive\Tests\Support\Shared\QueryCounter;
use Yiggle\Hive\Tests\Support\Shared\RecordingCacheManager;
use Yiggle\Hive\Tests\Support\Shared\RecordingDomainEventCollector;
use Yiggle\Hive\Tests\Support\Shared\RecordingLogger;
use Yiggle\Hive\Tests\Support\Submission\RecordingAvailability;
use Yiggle\Hive\Tests\Support\Translation\StrictTranslator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->public();

    $services->set(StrictTranslator::class)
        ->decorate('translator')
        ->args([service('.inner')]);

    $services->set('logger', RecordingLogger::class)
        ->autowire(false)
        ->autoconfigure(false);

    $services->set(SubmissionCsvExporter::class);

    $services->set(QueryCounter::class)
        ->tag('doctrine.middleware');

    $services->set(SubmissionCreator::class);

    $services->set(TestFlowController::class)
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

    // The settings sections a Sulu host gets; the test kernel runs without enable_sulu.
    foreach ([
        FormGeneralSection::class, FormRegisteringSection::class, FormAfterSendingSection::class, FormPrivacySection::class,
        FormAdvancedSection::class, WebhooksSection::class, MailSenderSection::class, MailBrandingSection::class,
        AdminMailSection::class, CustomerMailSection::class, CancellationMailSection::class, FollowUpSection::class,
    ] as $section) {
        $services->set($section)->tag(FormSettingsSectionInterface::TAG);
    }

    $services->set(AdminConditionParser::class);

    $services->set(SuluFormSettingsAccess::class)
        ->autowire();
    $services->alias(FormSettingsAccessInterface::class, SuluFormSettingsAccess::class);
    $services->set(FormSettingsSections::class)
        ->autowire();
    // Sulu's, as the settings schema reads choices from a service with it.
    $services->set('sulu_admin.expression_language', ExpressionLanguage::class)
        ->args([null, [inline_service(ContainerExpressionLanguageProvider::class)->args([service('service_container')])]]);
    $services->set(SettingsSchema::class)
        ->autowire();
    $services->set(SettingsSchemaAdminController::class)
        ->autowire()
        ->tag('controller.service_arguments');
    // The choices providers settings fields read through `service()`; the locales need Sulu's webspaces.
    $services->set(FormLocaleValuesProvider::class, StaticValuesProvider::class)->public();
    $services->set(RenderVariantProviderValuesProvider::class)->public();
    $services->set(EmailFieldProvider::class)->autowire()->public();
    $services->set(PlaceUnitValuesProvider::class)->autowire()->public();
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

    $services->set(FormListColumns::class)
        ->autowire();

    $services->set(FormStructureRules::class)
        ->autowire();

    $services->set(FormStructureSynchronizer::class)
        ->autowire();

    $services->set(FormAggregateUpdater::class)
        ->autowire();

    $services->set(RecordingDomainEventCollector::class)
        ->public();
    $services->alias(DomainEventCollectorInterface::class, RecordingDomainEventCollector::class);

    // Sulu's own TrashManager over an in-memory trash item repository; the handler is what a Sulu host gets.
    $services->set(InMemoryTrashItemRepository::class);
    $services->alias(TrashItemRepositoryInterface::class, InMemoryTrashItemRepository::class);
    $services->set(FormTrashItemHandler::class);
    $handlers = service_locator([
        FormTrashItemHandler::getResourceKey() => service(FormTrashItemHandler::class),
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
    $services->set(FormReferences::class);
    $services->alias(FormReferencesInterface::class, FormReferences::class);
    $services->alias(StepFieldRemoverInterface::class, DoctrineStepFieldRemover::class);

    $services->load(
        'Yiggle\\Hive\\Form\\Application\\Admin\\MessageHandler\\',
        '../../src/Form/Application/Admin/MessageHandler/'
    );

    $services->set(FormList::class)
        ->autowire()
        ->arg('$fieldDescriptorFactory', service(UnavailableListServices::class))
        ->arg('$listBuilderFactory', service(UnavailableListServices::class))
        ->arg('$restHelper', service(UnavailableListServices::class));

    $services->set(FormAdminController::class)
        ->autowire()
        ->public()
        ->tag('controller.service_arguments');

    $services->set(SubmissionExportController::class)
        ->autowire()
        ->public()
        ->tag('controller.service_arguments');

    $services->set(TestAdminMailRecipient::class);
    $services->alias(AdminMailRecipientInterface::class, TestAdminMailRecipient::class);

    $services->set(TestMailController::class)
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
    $services->set(SubmissionAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(CancelSubmissionAdminController::class)
        ->tag('controller.service_arguments');
    $services->set(InboxFilterController::class)
        ->tag('controller.service_arguments');
    $services->load(
        'Yiggle\\Hive\\Submission\\Application\\Admin\\MessageHandler\\',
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
        'Yiggle\\Hive\\Notification\\Application\\Webhook\\Admin\\MessageHandler\\',
        '../../src/Notification/Application/Webhook/Admin/MessageHandler/'
    );

    // Webhook posts never leave the test process; tests queue the receiver's answers on this client.
    $services->set('yiggle_hive.test.webhook_http_client', MockHttpClient::class)
        ->public();
    $services->set(WebhookSender::class)
        ->arg('$httpClient', service('yiggle_hive.test.webhook_http_client'));
};
