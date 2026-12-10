<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Pricing\Application\PriceCalculator;
use Yiggle\Hive\Shared\Infrastructure\Symfony\Routing\ModuleRoutes;

/*
 * Pricing context: what a form costs, its price lines, the receipt and the order summary. Like every money context
 * it registers nothing while yiggle_hive.commerce.enabled is false.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /** @var array{commerce: array{enabled: bool}} $config */
    $config = $builder->getParameter('yiggle_hive.config');
    if (! $config['commerce']['enabled']) {
        return;
    }

    ModuleRoutes::add($builder, website: ['@YiggleHiveBundle/src/Pricing/UserInterface/Controller/Website/']);

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Yiggle\\Hive\\Pricing\\', '../../src/Pricing/');

    $services->alias(PriceCalculatorInterface::class, PriceCalculator::class);
};
