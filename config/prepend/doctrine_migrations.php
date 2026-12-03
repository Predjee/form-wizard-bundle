<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;

/*
 * Registers the bundle migrations (ADR 012). Prepended, so a host mapping for the same namespace wins.
 */
return static function (ContainerBuilder $builder): void {
    if (! $builder->hasExtension('doctrine_migrations')) {
        return;
    }

    $builder->prependExtensionConfig('doctrine_migrations', [
        'migrations_paths' => [
            'Yiggle\\FormWizardBundle\\Migrations' => \dirname(__DIR__, 2) . '/migrations',
        ],
    ]);
};
