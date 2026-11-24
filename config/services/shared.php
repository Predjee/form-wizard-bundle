<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardAdmin;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Content\PropertyResolver\WizardSelectionPropertyResolver;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Content\ResourceLoader\WizardResourceLoader;
use Yiggle\FormWizardBundle\Infrastructure\Symfony\Routing\FormWizardRouteLoader;

/*
 * Shared kernel, messages and the code that is not part of a context yet (src/Application, src/Infrastructure).
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /** @var array{enable_sulu: bool} $config */
    $config = $builder->getParameter('yiggle_form_wizard.config');

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Yiggle\\FormWizardBundle\\Shared\\', '../../src/Shared/');
    $services->load('Yiggle\\FormWizardBundle\\Message\\', '../../src/Message/');
    $services->load('Yiggle\\FormWizardBundle\\Application\\', '../../src/Application/');
    $services->load('Yiggle\\FormWizardBundle\\Infrastructure\\', '../../src/Infrastructure/')
        ->exclude([
            __DIR__ . '/../../src/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Infrastructure/Symfony/DependencyInjection/',
        ]);

    $services->set('yiggle_form_wizard.uri_signer', UriSigner::class)
        ->args([param('kernel.secret'), 'fw_sig']);

    $services->get(FormWizardRouteLoader::class)->tag('routing.loader');

    if (! $config['enable_sulu']) {
        return;
    }

    $services->load('Yiggle\\FormWizardBundle\\Infrastructure\\Sulu\\', '../../src/Infrastructure/Sulu/');

    $services->get(FormWizardAdmin::class)
        ->tag('sulu.admin');

    $services->get(WizardSelectionPropertyResolver::class)
        ->tag('sulu.property_resolver', [
            'type' => 'single_wizard_selection',
        ]);

    $services->get(WizardResourceLoader::class)
        ->tag('sulu.resource_loader', [
            'alias' => FormWizardKeys::RESOURCE_KEY_FORMS,
        ]);
};
