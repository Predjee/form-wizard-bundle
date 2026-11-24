<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Application\Pricing\NullPriceCalculator;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Infrastructure\Doctrine\WizardFormRepository;
use Yiggle\FormWizardBundle\Infrastructure\Symfony\Routing\FormWizardRouteLoader;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Symfony\SubmissionMailer;
use Yiggle\FormWizardBundle\Processing\Application\Query\ProcessingQueryInterface;
use Yiggle\FormWizardBundle\Processing\Application\Queue\MessageQueueInterface;
use Yiggle\FormWizardBundle\Processing\Application\Queue\WorkerHeartbeatInterface;
use Yiggle\FormWizardBundle\Processing\Infrastructure\Doctrine\DoctrineProcessingQuery;
use Yiggle\FormWizardBundle\Processing\Infrastructure\Messenger\MessageQueueInspector;
use Yiggle\FormWizardBundle\Processing\Infrastructure\Messenger\WorkerHeartbeat;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Export\SpreadsheetExportWriterInterface;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionExportSourceInterface;
use Yiggle\FormWizardBundle\Submission\Application\Provider\WizardFormProviderInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\DoctrineWizardFormProvider;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\WizardSubmissionRepository;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Export\XlsxExportWriter;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Security\ReturnUrlService;
use Yiggle\FormWizardBundle\Webhook\Domain\Repository\WebhookAttemptRepositoryInterface;
use Yiggle\FormWizardBundle\Webhook\Infrastructure\Doctrine\WebhookAttemptRepository;

return static function (ContainerConfigurator $container): void {

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Yiggle\\FormWizardBundle\\', '../src/')
        ->exclude([
            __DIR__ . '/../src/Entity/',
            __DIR__ . '/../src/Form/Application/Admin/',
            __DIR__ . '/../src/YiggleFormWizardBundle.php',
            __DIR__ . '/../src/DependencyInjection/',
            __DIR__ . '/../src/Infrastructure/Sulu/',
            __DIR__ . '/../src/Mail/Infrastructure/Sulu/',
            __DIR__ . '/../src/Upload/Infrastructure/Sulu/',
            __DIR__ . '/../src/Mail/UserInterface/Controller/Admin/',
            __DIR__ . '/../src/Webhook/UserInterface/Controller/Admin/',
            __DIR__ . '/../src/Processing/UserInterface/Controller/Admin/',
            __DIR__ . '/../src/Form/Infrastructure/Sulu/',
            __DIR__ . '/../src/Form/UserInterface/Controller/Admin/',
            __DIR__ . '/../src/Form/UserInterface/Admin/Resource/',
            __DIR__ . '/../src/Commerce/',
            __DIR__ . '/../src/Form/Infrastructure/Maker/',
            __DIR__ . '/../src/Submission/Infrastructure/Captcha/',
            __DIR__ . '/../src/Submission/Infrastructure/Scheduler/',
            __DIR__ . '/../src/Submission/UserInterface/Controller/Admin/',
            __DIR__ . '/../src/Submission/UserInterface/Twig/Component/',
            __DIR__ . '/../src/Submission/UserInterface/Controller/Website/WizardContentController.php',
        ]);

    $services->alias(WizardFormProviderInterface::class, DoctrineWizardFormProvider::class)->public();
    $services->alias(WizardFormRepositoryInterface::class, WizardFormRepository::class);
    $services->alias(WizardSubmissionRepositoryInterface::class, WizardSubmissionRepository::class);
    $services->alias(SubmissionAdminQueryInterface::class, WizardSubmissionRepository::class);
    $services->alias(SubmissionExportSourceInterface::class, WizardSubmissionRepository::class);
    $services->alias(SpreadsheetExportWriterInterface::class, XlsxExportWriter::class);
    $services->alias(WebhookAttemptRepositoryInterface::class, WebhookAttemptRepository::class);
    $services->alias(MessageQueueInterface::class, MessageQueueInspector::class);
    $services->alias(WorkerHeartbeatInterface::class, WorkerHeartbeat::class);
    $services->alias(ProcessingQueryInterface::class, DoctrineProcessingQuery::class);

    $services->set('yiggle_form_wizard.uri_signer', UriSigner::class)
        ->args([param('kernel.secret'), 'fw_sig']);

    $services->get(ReturnUrlService::class)
        ->arg('$uriSigner', service('yiggle_form_wizard.uri_signer'));

    $services->get(SubmissionMailer::class)
        ->arg('$defaultFromEmail', param('yiggle_form_wizard.notifiers.email.default_from_email'))
        ->arg('$defaultFromName', param('yiggle_form_wizard.notifiers.email.default_from_name'));

    $services->get(FormWizardRouteLoader::class)->tag('routing.loader');

    // Commerce replaces this alias with its price calculator.
    $services->alias(PriceCalculatorInterface::class, NullPriceCalculator::class);

    $services->alias(ConditionEvaluatorInterface::class, ConditionEvaluator::class);
};
