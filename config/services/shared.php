<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationsCheck;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Symfony\Routing\FormWizardRouteLoader;

/*
 * Shared kernel: money, Doctrine and Symfony plumbing used by every context.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    // Compiler passes are instantiated by the bundle class, not the container.
    $services->load('Yiggle\\FormWizardBundle\\Shared\\', '../../src/Shared/')
        ->exclude([__DIR__ . '/../../src/Shared/Infrastructure/Symfony/DependencyInjection/']);

    $services->set('yiggle_form_wizard.uri_signer', UriSigner::class)
        ->args([param('kernel.secret'), 'fw_sig']);

    $services->get(FormWizardRouteLoader::class)->tag('routing.loader');

    // DoctrineMigrationsBundle is optional; the check reports it when missing.
    $services->get(MigrationsCheck::class)
        ->arg('$migrations', service('doctrine.migrations.dependency_factory')->nullOnInvalid());
};
