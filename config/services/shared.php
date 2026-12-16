<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Yiggle\Hive\Shared\Application\Check\SetupCheckParameters;
use Yiggle\Hive\Shared\Application\RateLimit\RateLimitPolicy;
use Yiggle\Hive\Shared\Application\Url\SubmissionFlowQuery;
use Yiggle\Hive\Shared\Infrastructure\Doctrine\Migration\MigrationsCheck;
use Yiggle\Hive\Shared\Infrastructure\Scheduler\YiggleHiveScheduleProvider;
use Yiggle\Hive\Shared\Infrastructure\Symfony\Routing\HiveRouteLoader;
use Yiggle\Hive\Shared\Infrastructure\Symfony\Routing\ModuleRoutes;

/*
 * Shared kernel: money, Doctrine and Symfony plumbing used by every context.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /** @var array{commerce: array{enabled: bool}} $config */
    $config = $builder->getParameter('yiggle_hive.config');
    // The switch of the money contexts (Pricing, Discount, Tax, Payment, Ordering); each one registers nothing while
    // it is off and adds its controller directories when it is on.
    $builder->setParameter('yiggle_hive.commerce.enabled', $config['commerce']['enabled']);
    $builder->setParameter(ModuleRoutes::PARAMETER, []);
    $builder->setParameter(SetupCheckParameters::QUEUED_MESSAGES, []);

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    // Compiler passes are instantiated by the bundle class, not the container.
    $services->load('Yiggle\\Hive\\Shared\\', '../../src/Shared/')
        ->exclude([
            __DIR__ . '/../../src/Shared/Infrastructure/Symfony/DependencyInjection/',
            __DIR__ . '/../../src/Shared/Infrastructure/Scheduler/',
        ]);

    if (interface_exists(\Symfony\Component\Scheduler\ScheduleProviderInterface::class)) {
        $services->set(YiggleHiveScheduleProvider::class);
    }

    $services->set('yiggle_hive.uri_signer', UriSigner::class)
        ->args([param('kernel.secret'), SubmissionFlowQuery::SIGNATURE]);

    $services->get(HiveRouteLoader::class)->tag('routing.loader');

    // DoctrineMigrationsBundle is optional; the check reports it when missing.
    $services->get(MigrationsCheck::class)
        ->arg('$migrations', service('doctrine.migrations.dependency_factory')->nullOnInvalid());

    $services->set(RateLimitPolicy::STORAGE, CacheStorage::class)
        ->args([service('cache.app')]);
};
