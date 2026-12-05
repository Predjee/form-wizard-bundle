<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionActivityLogInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAnswerSourceInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\FormWizardBundle\Submission\Application\Completion\DirectCompletionGate;
use Yiggle\FormWizardBundle\Submission\Application\Export\SpreadsheetExportWriterInterface;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionExportSourceInterface;
use Yiggle\FormWizardBundle\Submission\Application\Provider\WizardFormProviderInterface;
use Yiggle\FormWizardBundle\Submission\Application\Receipt\NoStoredReceipts;
use Yiggle\FormWizardBundle\Submission\Application\Receipt\StoredReceiptsInterface;
use Yiggle\FormWizardBundle\Submission\Application\Security\CaptchaVerifierInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\ReservationRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Captcha\TurnstileCaptchaVerifier;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\DoctrineWizardFormProvider;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\ReservationRepository;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\WizardSubmissionRepository;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Export\XlsxExportWriter;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Scheduler\PurgeExpiredSubmissionsHandler;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Scheduler\RetentionScheduleProvider;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Security\ReturnUrlService;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Activity\SuluSubmissionActivityLog;
use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Website\WizardContentController;
use Yiggle\FormWizardBundle\Submission\UserInterface\HttpCache\WizardPageCacheLifetime;
use Yiggle\FormWizardBundle\Submission\UserInterface\Preview\PreviewPageResolverInterface;
use Yiggle\FormWizardBundle\Submission\UserInterface\Preview\SuluPreviewPageResolver;
use Yiggle\FormWizardBundle\Submission\UserInterface\Twig\Component\FormWizard;

/*
 * Submission context: running a wizard, completion, capacity, retention, spam protection and the website theme.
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
    $config = $builder->getParameter('yiggle_form_wizard.config');
    $builder->setParameter('yiggle_form_wizard.capacity.reservation_minutes', $config['capacity']['reservation_minutes']);
    $builder->setParameter('yiggle_form_wizard.retention.months', $config['retention']['months']);
    $builder->setParameter('yiggle_form_wizard.retention.anonymize_paid', $config['retention']['anonymize_paid']);
    $builder->setParameter('yiggle_form_wizard.theme.classes', array_map(strval(...), $config['theme']['classes']));
    $builder->setParameter('yiggle_form_wizard.theme.heading_level', $config['theme']['heading_level']);
    $builder->setParameter('yiggle_form_wizard.theme.page_template', $config['theme']['page_template']);
    $builder->setParameter('yiggle_form_wizard.preview.template', $config['preview']['template']);
    foreach (['honeypot', 'min_seconds', 'max_completions', 'interval', 'max_previews', 'max_customer_mails', 'max_discount_attempts', 'max_vat_checks'] as $option) {
        $builder->setParameter('yiggle_form_wizard.spam_protection.' . $option, $config['spam_protection'][$option]);
    }

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    // Optional integrations and the Sulu parts have their own registration.
    $services->load('Yiggle\\FormWizardBundle\\Submission\\', '../../src/Submission/')
        ->exclude([
            __DIR__ . '/../../src/Submission/Application/Admin/Message/',
            __DIR__ . '/../../src/Submission/Application/Admin/MessageHandler/',
            __DIR__ . '/../../src/Submission/Infrastructure/Captcha/',
            __DIR__ . '/../../src/Submission/Infrastructure/Scheduler/',
            __DIR__ . '/../../src/Submission/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Submission/UserInterface/Controller/Admin/',
            __DIR__ . '/../../src/Submission/UserInterface/Controller/Website/WizardContentController.php',
            __DIR__ . '/../../src/Submission/UserInterface/FieldType/AbstractWizardFieldTypeHandler.php',
            __DIR__ . '/../../src/Submission/UserInterface/HttpCache/',
            __DIR__ . '/../../src/Submission/UserInterface/Preview/SuluPreviewPageResolver.php',
            __DIR__ . '/../../src/Submission/UserInterface/Twig/Component/',
        ]);

    $services->alias(WizardFormProviderInterface::class, DoctrineWizardFormProvider::class)->public();
    $services->alias(SubmissionAdminQueryInterface::class, WizardSubmissionRepository::class);
    $services->alias(SubmissionExportSourceInterface::class, WizardSubmissionRepository::class);
    $services->alias(SubmissionAnswerSourceInterface::class, WizardSubmissionRepository::class);
    $services->alias(SpreadsheetExportWriterInterface::class, XlsxExportWriter::class);
    $services->alias(ReservationRepositoryInterface::class, ReservationRepository::class);

    $services->get(ReturnUrlService::class)
        ->arg('$uriSigner', service('yiggle_form_wizard.uri_signer'));

    // Commerce replaces this alias with its payment gate.
    $services->alias(CompletionGateInterface::class, DirectCompletionGate::class);
    // Commerce replaces this alias with its orders.
    $services->alias(StoredReceiptsInterface::class, NoStoredReceipts::class);

    if ($config['enable_sulu']) {
        $services->load(
            'Yiggle\\FormWizardBundle\\Submission\\UserInterface\\Controller\\Admin\\',
            '../../src/Submission/UserInterface/Controller/Admin/'
        );
        $services->load('Yiggle\\FormWizardBundle\\Submission\\Infrastructure\\Sulu\\', '../../src/Submission/Infrastructure/Sulu/');
        // Admin writes are messages on Sulu's bus, which only exists with Sulu.
        $services->load(
            'Yiggle\\FormWizardBundle\\Submission\\Application\\Admin\\MessageHandler\\',
            '../../src/Submission/Application/Admin/MessageHandler/'
        );
        $services->alias(SubmissionActivityLogInterface::class, SuluSubmissionActivityLog::class);

        $services->set(WizardPageCacheLifetime::class)
            ->arg('$lifetimes', service('sulu_http_cache.cache_lifetime.request_store')->nullOnInvalid())
            ->arg('$capacity', service(CapacityService::class)->nullOnInvalid())
            ->arg('$reservationMinutes', param('yiggle_form_wizard.capacity.reservation_minutes'));

        $services->set(WizardContentController::class)
            ->public()
            ->tag('controller.service_arguments');

        $services->set(SuluPreviewPageResolver::class);
        $services->alias(PreviewPageResolverInterface::class, SuluPreviewPageResolver::class);
    }

    if (class_exists(\Symfony\UX\TwigComponent\Attribute\AsTwigComponent::class)) {
        $container->services()->set(FormWizard::class)->autoconfigure();
    }

    if (interface_exists(\Symfony\Component\Scheduler\ScheduleProviderInterface::class)) {
        $container->services()->set(RetentionScheduleProvider::class)->autoconfigure();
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
};
