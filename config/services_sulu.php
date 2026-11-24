<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAdminSections;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateUpdater;
use Yiggle\FormWizardBundle\Form\Application\Media\MediaUrlResolverInterface;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin\EmailFieldProvider;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin\RenderVariantProviderValuesProvider;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardAdmin;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Content\PropertyResolver\WizardSelectionPropertyResolver;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Content\ResourceLoader\WizardResourceLoader;
use Yiggle\FormWizardBundle\Mail\Application\Port\AdminMailRecipientInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\MailLogoUrlResolverInterface;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\SuluAdminMailRecipient;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\SuluMailLogoUrlResolver;
use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Website\WizardContentController;
use Yiggle\FormWizardBundle\Upload\Application\Download\FileDownloadUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Upload\Infrastructure\Sulu\SuluFileDownloadUrlGenerator;

return static function (ContainerConfigurator $container): void {

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load(
        'Yiggle\\FormWizardBundle\\Infrastructure\\Sulu\\',
        '../src/Infrastructure/Sulu/'
    );
    $services->load('Yiggle\\FormWizardBundle\\Form\\Infrastructure\\Sulu\\', '../src/Form/Infrastructure/Sulu/');
    $services->load('Yiggle\\FormWizardBundle\\Mail\\Infrastructure\\Sulu\\', '../src/Mail/Infrastructure/Sulu/');
    $services->load('Yiggle\\FormWizardBundle\\Upload\\Infrastructure\\Sulu\\', '../src/Upload/Infrastructure/Sulu/');
    $services->load(
        'Yiggle\\FormWizardBundle\\Mail\\UserInterface\\Controller\\Admin\\',
        '../src/Mail/UserInterface/Controller/Admin/'
    );
    $services->load(
        'Yiggle\\FormWizardBundle\\Webhook\\UserInterface\\Controller\\Admin\\',
        '../src/Webhook/UserInterface/Controller/Admin/'
    );
    $services->load(
        'Yiggle\\FormWizardBundle\\Form\\UserInterface\\Controller\\Admin\\',
        '../src/Form/UserInterface/Controller/Admin/'
    );
    $services->load(
        'Yiggle\\FormWizardBundle\\Submission\\UserInterface\\Controller\\Admin\\',
        '../src/Submission/UserInterface/Controller/Admin/'
    );
    $services->load(
        'Yiggle\\FormWizardBundle\\Processing\\UserInterface\\Controller\\Admin\\',
        '../src/Processing/UserInterface/Controller/Admin/'
    );
    // The admin use case lives with its input DTOs, which the core service set excludes.
    $services->set(WizardFormAdminSections::class);
    $services->set(WizardFormAggregateUpdater::class);

    $services->get(FormWizardAdmin::class)
        ->tag('sulu.admin');

    // Interfaces live in the core service set, so they are not aliased automatically.
    $services->alias(AdminMailRecipientInterface::class, SuluAdminMailRecipient::class);
    $services->alias(MailLogoUrlResolverInterface::class, SuluMailLogoUrlResolver::class);
    $services->alias(MediaUrlResolverInterface::class, SuluMailLogoUrlResolver::class);
    $services->alias(FileDownloadUrlGeneratorInterface::class, SuluFileDownloadUrlGenerator::class);

    $services->get(WizardSelectionPropertyResolver::class)
        ->tag('sulu.property_resolver', [
            'type' => 'single_wizard_selection',
        ]);

    $services->get(WizardResourceLoader::class)
        ->tag('sulu.resource_loader', [
            'alias' => FormWizardKeys::RESOURCE_KEY_FORMS,
        ]);

    $services->get(EmailFieldProvider::class)->public();
    $services->get(RenderVariantProviderValuesProvider::class)->public();

    $services->set(WizardContentController::class)
        ->autowire()
        ->autoconfigure()
        ->public()
        ->tag('controller.service_arguments');
};
