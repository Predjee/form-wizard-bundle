<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;

/*
 * Framework and Sulu configuration shared by every context.
 */
return static function (ContainerBuilder $builder): void {
    $bundlePath = \dirname(__DIR__, 2);

    $builder->prependExtensionConfig('framework', [
        'html_sanitizer' => [
            'sanitizers' => [
                'yiggle_form_wizard.admin_html' => [
                    'allow_safe_elements' => true,
                    'allowed_link_schemes' => ['http', 'https', 'mailto', 'tel'],
                    'drop_elements' => ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form'],
                ],
            ],
        ],
    ]);

    $builder->prependExtensionConfig('framework', [
        'translator' => [
            'paths' => [$bundlePath . '/translations'],
        ],
    ]);

    if (class_exists(\Symfony\Component\AssetMapper\AssetMapper::class)) {
        $builder->prependExtensionConfig('framework', [
            'asset_mapper' => [
                'paths' => [
                    $bundlePath . '/assets/styles' => 'yiggle/form-wizard-bundle',
                    // Same logical path a host used to map by hand, so both setups keep working.
                    $bundlePath . '/assets/controllers' => 'yiggle/form-wizard-bundle/controllers',
                ],
            ],
        ]);
    }

    if (! $builder->hasExtension('sulu_admin')) {
        return;
    }

    $builder->prependExtensionConfig('sulu_admin', [
        'lists' => [
            'directories' => [$bundlePath . '/config/lists'],
        ],
        'forms' => [
            'directories' => [$bundlePath . '/config/forms'],
        ],
    ]);
};
