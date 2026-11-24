<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Yiggle\FormWizardBundle\Infrastructure\Commerce\Sulu\Provider\PaymentProviderValuesProvider;

/*
 * Sulu admin parts of the commerce module (discount code API, payment provider choices).
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load(
        'Yiggle\\FormWizardBundle\\Infrastructure\\Commerce\\Sulu\\',
        '../src/Infrastructure/Commerce/Sulu/'
    );

    $services->get(PaymentProviderValuesProvider::class)->public();
};
