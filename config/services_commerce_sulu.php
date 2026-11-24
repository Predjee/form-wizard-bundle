<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\PaymentProviderValuesProvider;

/*
 * Sulu admin parts of the commerce module (discount code API, payment provider choices).
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load(
        'Yiggle\\FormWizardBundle\\Commerce\\Infrastructure\\Sulu\\',
        '../src/Commerce/Infrastructure/Sulu/'
    );
    $services->load(
        'Yiggle\\FormWizardBundle\\Commerce\\UserInterface\\Controller\\Admin\\',
        '../src/Commerce/UserInterface/Controller/Admin/'
    );

    $services->get(PaymentProviderValuesProvider::class)->public();
};
