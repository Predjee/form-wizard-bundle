<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Upload\Application\Download\FileDownloadUrlGeneratorInterface;
use Yiggle\Hive\Upload\Infrastructure\Scheduler\PurgeUnfinishedUploadsHandler;
use Yiggle\Hive\Upload\Infrastructure\Scheduler\UnfinishedUploadTasks;
use Yiggle\Hive\Upload\Infrastructure\Sulu\SuluFileDownloadUrlGenerator;

/*
 * Upload context: storing and serving uploaded files.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /** @var array{enable_sulu: bool, uploads: array{filesystem: ?string, directory: string, max_file_size_mb: int}} $config */
    $config = $builder->getParameter('yiggle_hive.config');
    $builder->setParameter('yiggle_hive.uploads.max_file_size_mb', $config['uploads']['max_file_size_mb']);

    $services = $container->services();

    if (\is_string($config['uploads']['filesystem']) && $config['uploads']['filesystem'] !== '') {
        $services->alias('yiggle_hive.uploads.filesystem', $config['uploads']['filesystem']);
    } else {
        $services->set('yiggle_hive.uploads.filesystem.adapter', LocalFilesystemAdapter::class)
            ->args([$config['uploads']['directory']]);
        $services->set('yiggle_hive.uploads.filesystem', Filesystem::class)
            ->args([service('yiggle_hive.uploads.filesystem.adapter')]);
    }

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Yiggle\\Hive\\Upload\\', '../../src/Upload/')
        ->exclude([
            __DIR__ . '/../../src/Upload/Infrastructure/Scheduler/',
            __DIR__ . '/../../src/Upload/Infrastructure/Sulu/',
        ]);

    if (interface_exists(\Symfony\Component\Scheduler\ScheduleProviderInterface::class)) {
        $services->set(UnfinishedUploadTasks::class);
        $services->set(PurgeUnfinishedUploadsHandler::class);
    }

    if ($config['enable_sulu']) {
        $services->load('Yiggle\\Hive\\Upload\\Infrastructure\\Sulu\\', '../../src/Upload/Infrastructure/Sulu/');
        $services->alias(FileDownloadUrlGeneratorInterface::class, SuluFileDownloadUrlGenerator::class);
    }
};
