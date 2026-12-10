<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\Hive\Shared\Application\Url\WizardQuery;
use Yiggle\Hive\Shared\Infrastructure\Compat\DeprecatedCommandName;
use Yiggle\Hive\Shared\Infrastructure\Compat\FormWizardNames;
use Yiggle\Hive\Shared\Infrastructure\Doctrine\Migration\MigrationsCheck;
use Yiggle\Hive\Shared\Infrastructure\Scheduler\YiggleHiveScheduleProvider;
use Yiggle\Hive\Shared\Infrastructure\Symfony\Routing\FormWizardRouteLoader;

/*
 * Shared kernel: money, Doctrine and Symfony plumbing used by every context.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    // Compiler passes are instantiated by the bundle class, not the container.
    $services->load('Yiggle\\Hive\\Shared\\', '../../src/Shared/')
        ->exclude([
            __DIR__ . '/../../src/Shared/Infrastructure/Symfony/DependencyInjection/',
            __DIR__ . '/../../src/Shared/Infrastructure/Compat/DeprecatedCommandName.php',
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

    $services->set('yiggle_hive.uri_signer', UriSigner::class)
        ->args([param('kernel.secret'), WizardQuery::SIGNATURE]);

    $services->get(FormWizardRouteLoader::class)->tag('routing.loader');

    // DoctrineMigrationsBundle is optional; the check reports it when missing.
    $services->get(MigrationsCheck::class)
        ->arg('$migrations', service('doctrine.migrations.dependency_factory')->nullOnInvalid());
};
