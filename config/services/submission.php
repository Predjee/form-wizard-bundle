<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Yiggle\Hive\Shared\Application\Check\SetupCheckParameters;
use Yiggle\Hive\Shared\Application\RateLimit\RateLimitPolicy;
use Yiggle\Hive\Submission\Application\Admin\SubmissionActivityLogInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAnswerSourceInterface;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\Hive\Submission\Application\Completion\DirectCompletionGate;
use Yiggle\Hive\Submission\Application\Export\SpreadsheetExportWriterInterface;
use Yiggle\Hive\Submission\Application\Export\SubmissionExportSourceInterface;
use Yiggle\Hive\Submission\Application\Message\ProcessSubmission;
use Yiggle\Hive\Submission\Application\Provider\FormProviderInterface;
use Yiggle\Hive\Submission\Application\Receipt\NoStoredReceipts;
use Yiggle\Hive\Submission\Application\Receipt\StoredReceiptsInterface;
use Yiggle\Hive\Submission\Application\Security\CaptchaVerifierInterface;
use Yiggle\Hive\Submission\Domain\Repository\FormDefinitionRecordsInterface;
use Yiggle\Hive\Submission\Domain\Repository\ReservationRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;
use Yiggle\Hive\Submission\Infrastructure\Captcha\TurnstileCaptchaVerifier;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\DoctrineFormProvider;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\FormDefinitionRecords;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\ReservationRepository;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\SubmissionRepository;
use Yiggle\Hive\Submission\Infrastructure\Export\XlsxExportWriter;
use Yiggle\Hive\Submission\Infrastructure\Scheduler\PurgeExpiredSubmissionsHandler;
use Yiggle\Hive\Submission\Infrastructure\Scheduler\RetentionTasks;
use Yiggle\Hive\Submission\Infrastructure\Security\ReturnUrlService;
use Yiggle\Hive\Submission\Infrastructure\Sulu\Activity\SuluSubmissionActivityLog;
use Yiggle\Hive\Submission\UserInterface\Controller\Website\FormContentController;
use Yiggle\Hive\Submission\UserInterface\HttpCache\FormPageCacheLifetime;
use Yiggle\Hive\Submission\UserInterface\Preview\PreviewPageResolverInterface;
use Yiggle\Hive\Submission\UserInterface\Preview\SuluPreviewPageResolver;
use Yiggle\Hive\Submission\UserInterface\Security\SpamGuard;
use Yiggle\Hive\Submission\UserInterface\Twig\Component\HiveForm;

/*
 * Submission context: running a form, completion, capacity, retention, spam protection and the website theme.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /**
     * @var array{
     *     enable_sulu: bool,
     *     capacity: array{reservation_minutes: int},
     *     retention: array{months: ?int, anonymize_paid: bool},
     *     theme: array{classes: array<string, mixed>, heading_level: int, page_template: ?string},
     *     preview: array{template: ?string},
     *     spam_protection: array{
     *         honeypot: bool,
     *         min_seconds: int,
     *         max_completions: int,
     *         interval: int,
     *         max_previews: int,
     *         max_customer_mails: int,
     *         max_discount_attempts: int,
     *         max_vat_checks: int,
     *         captcha: array{provider: ?string, site_key: ?string, secret_key: ?string},
     *     },
     * } $config
     */
    $config = $builder->getParameter('yiggle_hive.config');
    SetupCheckParameters::addQueuedMessages($builder, ProcessSubmission::class);
    $builder->setParameter('yiggle_hive.capacity.reservation_minutes', $config['capacity']['reservation_minutes']);
    $builder->setParameter('yiggle_hive.retention.months', $config['retention']['months']);
    $builder->setParameter('yiggle_hive.retention.anonymize_paid', $config['retention']['anonymize_paid']);
    $builder->setParameter('yiggle_hive.theme.classes', array_map(strval(...), $config['theme']['classes']));
    $builder->setParameter('yiggle_hive.theme.heading_level', $config['theme']['heading_level']);
    $builder->setParameter('yiggle_hive.theme.page_template', $config['theme']['page_template']);
    $builder->setParameter('yiggle_hive.preview.template', $config['preview']['template']);
    foreach (['honeypot', 'min_seconds'] as $option) {
        $builder->setParameter('yiggle_hive.spam_protection.' . $option, $config['spam_protection'][$option]);
    }

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    // Optional integrations and the Sulu parts have their own registration.
    $services->load('Yiggle\\Hive\\Submission\\', '../../src/Submission/')
        ->exclude([
            __DIR__ . '/../../src/Submission/Application/Admin/Message/',
            __DIR__ . '/../../src/Submission/Application/Admin/MessageHandler/',
            __DIR__ . '/../../src/Submission/Infrastructure/Captcha/',
            __DIR__ . '/../../src/Submission/Infrastructure/Scheduler/',
            __DIR__ . '/../../src/Submission/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Submission/UserInterface/Controller/Admin/',
            __DIR__ . '/../../src/Submission/UserInterface/Controller/Website/FormContentController.php',
            __DIR__ . '/../../src/Submission/UserInterface/FieldType/AbstractFieldTypeHandler.php',
            __DIR__ . '/../../src/Submission/UserInterface/HttpCache/',
            __DIR__ . '/../../src/Submission/UserInterface/Preview/SuluPreviewPageResolver.php',
            __DIR__ . '/../../src/Submission/UserInterface/Twig/Component/',
        ]);

    $services->alias(FormProviderInterface::class, DoctrineFormProvider::class)->public();
    $services->alias(SubmissionRepositoryInterface::class, SubmissionRepository::class);
    $services->alias(FormDefinitionRecordsInterface::class, FormDefinitionRecords::class);
    $services->alias(SubmissionAdminQueryInterface::class, SubmissionRepository::class);
    $services->alias(SubmissionExportSourceInterface::class, SubmissionRepository::class);
    $services->alias(SubmissionAnswerSourceInterface::class, SubmissionRepository::class);
    $services->alias(SpreadsheetExportWriterInterface::class, XlsxExportWriter::class);
    $services->alias(ReservationRepositoryInterface::class, ReservationRepository::class);

    $services->get(ReturnUrlService::class)
        ->arg('$uriSigner', service('yiggle_hive.uri_signer'));

    // Payment replaces this alias with its payment gate.
    $services->alias(CompletionGateInterface::class, DirectCompletionGate::class);
    // Ordering replaces this alias with its orders.
    $services->alias(StoredReceiptsInterface::class, NoStoredReceipts::class);

    if ($config['enable_sulu']) {
        $services->load(
            'Yiggle\\Hive\\Submission\\UserInterface\\Controller\\Admin\\',
            '../../src/Submission/UserInterface/Controller/Admin/'
        );
        $services->load('Yiggle\\Hive\\Submission\\Infrastructure\\Sulu\\', '../../src/Submission/Infrastructure/Sulu/');
        // Admin writes are messages on Sulu's bus, which only exists with Sulu.
        $services->load(
            'Yiggle\\Hive\\Submission\\Application\\Admin\\MessageHandler\\',
            '../../src/Submission/Application/Admin/MessageHandler/'
        );
        $services->alias(SubmissionActivityLogInterface::class, SuluSubmissionActivityLog::class);

        $services->set(FormPageCacheLifetime::class)
            ->arg('$lifetimes', service('sulu_http_cache.cache_lifetime.request_store')->nullOnInvalid())
            ->arg('$capacity', service(CapacityService::class)->nullOnInvalid())
            ->arg('$reservationMinutes', param('yiggle_hive.capacity.reservation_minutes'));

        $services->set(FormContentController::class)
            ->public()
            ->tag('controller.service_arguments');

        $services->set(SuluPreviewPageResolver::class);
        $services->alias(PreviewPageResolverInterface::class, SuluPreviewPageResolver::class);
    }

    if (class_exists(\Symfony\UX\TwigComponent\Attribute\AsTwigComponent::class)) {
        $container->services()->set(HiveForm::class)->autoconfigure();
    }

    if (interface_exists(\Symfony\Component\Scheduler\ScheduleProviderInterface::class)) {
        $container->services()->set(RetentionTasks::class)->autoconfigure();
        $container->services()->set(PurgeExpiredSubmissionsHandler::class)->autowire()->autoconfigure();
    }

    $captcha = $config['spam_protection']['captcha'];
    if ($captcha['provider'] === 'turnstile') {
        $container->services()
            ->set(TurnstileCaptchaVerifier::class)
            ->autowire()
            ->arg('$siteKey', (string) $captcha['site_key'])
            ->arg('$secretKey', (string) $captcha['secret_key']);
        $container->services()->alias(CaptchaVerifierInterface::class, TurnstileCaptchaVerifier::class);
    }

    $services = $container->services();
    $services->set(SpamGuard::COMPLETION_LIMITER, RateLimiterFactory::class)
        ->args([
            RateLimitPolicy::of(SpamGuard::COMPLETION_LIMITER, $config['spam_protection']['max_completions'], $config['spam_protection']['interval']),
            service(RateLimitPolicy::STORAGE),
            service('lock.factory'),
        ]);
    $services->set(SpamGuard::PREVIEW_LIMITER, RateLimiterFactory::class)
        ->args([
            RateLimitPolicy::of(SpamGuard::PREVIEW_LIMITER, $config['spam_protection']['max_previews'], $config['spam_protection']['interval']),
            service(RateLimitPolicy::STORAGE),
            service('lock.factory'),
        ]);
};
