<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Yiggle\FormWizardBundle\Infrastructure\Commerce\Payment\Attribute\AsPaymentProvider;
use Yiggle\FormWizardBundle\Infrastructure\Commerce\Sulu\Controller\DiscountCodeAdminController;
use Yiggle\FormWizardBundle\Tests\Payment\TestPaymentProvider;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->public();

    $services->set(TestPaymentProvider::class)
        ->tag(AsPaymentProvider::TAG, [
            'alias' => 'test',
        ]);

    $services->set(DiscountCodeAdminController::class)
        ->tag('controller.service_arguments');
};
