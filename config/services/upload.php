<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Upload\Application\Download\FileDownloadUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Upload\Infrastructure\Sulu\SuluFileDownloadUrlGenerator;

/*
 * Upload context: storing and serving uploaded files.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /** @var array{enable_sulu: bool, uploads: array{filesystem: ?string, directory: string, max_file_size_mb: int}} $config */
    $config = $builder->getParameter('yiggle_form_wizard.config');
    $builder->setParameter('yiggle_form_wizard.uploads.max_file_size_mb', $config['uploads']['max_file_size_mb']);

    $services = $container->services();

    if (\is_string($config['uploads']['filesystem']) && $config['uploads']['filesystem'] !== '') {
        $services->alias('yiggle_form_wizard.uploads.filesystem', $config['uploads']['filesystem']);
    } else {
        $services->set('yiggle_form_wizard.uploads.filesystem.adapter', LocalFilesystemAdapter::class)
            ->args([$config['uploads']['directory']]);
        $services->set('yiggle_form_wizard.uploads.filesystem', Filesystem::class)
            ->args([service('yiggle_form_wizard.uploads.filesystem.adapter')]);
    }

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Yiggle\\FormWizardBundle\\Upload\\', '../../src/Upload/')
        ->exclude([
            __DIR__ . '/../../src/Upload/Infrastructure/Sulu/',
        ]);

    if ($config['enable_sulu']) {
        $services->load('Yiggle\\FormWizardBundle\\Upload\\Infrastructure\\Sulu\\', '../../src/Upload/Infrastructure/Sulu/');
        $services->alias(FileDownloadUrlGeneratorInterface::class, SuluFileDownloadUrlGenerator::class);
    }
};
