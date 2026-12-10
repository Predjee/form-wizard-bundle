<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\Hive\Shared\Application\Url\SubmissionFlowQuery;
use Yiggle\Hive\Shared\Infrastructure\Compat\DeprecatedCommandName;
use Yiggle\Hive\Shared\Infrastructure\Compat\FormWizardNames;
use Yiggle\Hive\Shared\Infrastructure\Compat\OldTwigFunctionNames;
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

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    // Compiler passes are instantiated by the bundle class, not the container.
    $services->load('Yiggle\\Hive\\Shared\\', '../../src/Shared/')
        ->exclude([
            __DIR__ . '/../../src/Shared/Infrastructure/Symfony/DependencyInjection/',
            __DIR__ . '/../../src/Shared/Infrastructure/Compat/DeprecatedCommandName.php',
            __DIR__ . '/../../src/Shared/Infrastructure/Compat/OldTwigFunctionNames.php',
            __DIR__ . '/../../src/Shared/Infrastructure/Scheduler/',
        ]);

    if (interface_exists(\Symfony\Component\Scheduler\ScheduleProviderInterface::class)) {
        $services->set(YiggleHiveScheduleProvider::class);
    }

    // The leading "|" registers each old name as a hidden, lazy command.
    foreach (FormWizardNames::OLD_COMMANDS as $oldName => $newName) {
        $services->set(FormWizardNames::NEW_ID_PREFIX . 'deprecated_command.' . $oldName, DeprecatedCommandName::class)
            ->autowire(false)
            ->args([$oldName, $newName])
            ->tag('console.command', [
                'command' => '|' . $oldName,
                'description' => sprintf('Deprecated, use "%s".', $newName),
            ]);
    }

    $services->set(OldTwigFunctionNames::class)
        ->autowire(false)
        ->args([service_closure('twig')]);

    $services->set('yiggle_hive.uri_signer', UriSigner::class)
        ->args([param('kernel.secret'), SubmissionFlowQuery::SIGNATURE]);

    $services->get(HiveRouteLoader::class)->tag('routing.loader');

    // DoctrineMigrationsBundle is optional; the check reports it when missing.
    $services->get(MigrationsCheck::class)
        ->arg('$migrations', service('doctrine.migrations.dependency_factory')->nullOnInvalid());
};
