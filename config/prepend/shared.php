<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Shared\Infrastructure\Compat\FormWizardNames;

/*
 * Framework and Sulu configuration shared by every context.
 */
return static function (ContainerBuilder $builder): void {
    $bundlePath = \dirname(__DIR__, 2);

    $builder->prependExtensionConfig('framework', [
        'html_sanitizer' => [
            'sanitizers' => [
                'yiggle_hive.admin_html' => [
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

    // Templates and host overrides under the names from before the rename keep working until 2.0 (ADR 023).
    if ($builder->hasExtension('twig')) {
        // Overrides live under Twig's default_path, the last configured one wins as in TwigBundle.
        $defaultPath = '%kernel.project_dir%/templates';
        foreach ($builder->getExtensionConfig('twig') as $twigConfig) {
            if (\is_string($twigConfig['default_path'] ?? null)) {
                $defaultPath = $twigConfig['default_path'];
            }
        }
        $oldOverrides = $builder->getParameterBag()->resolveValue($defaultPath) . '/bundles/' . FormWizardNames::OLD_BUNDLE_NAME;
        $builder->prependExtensionConfig('twig', [
            'paths' => [
                ...(is_dir($oldOverrides) ? [
                    $oldOverrides => 'YiggleHive',
                ] : []),
                $bundlePath . '/templates' => 'YiggleFormWizard',
            ],
        ]);
    }

    if (class_exists(\Symfony\Component\AssetMapper\AssetMapper::class)) {
        $builder->prependExtensionConfig('framework', [
            'asset_mapper' => [
                'paths' => [
                    $bundlePath . '/assets/styles' => 'yiggle/hive-bundle',
                    $bundlePath . '/assets/controllers' => 'yiggle/hive-bundle/controllers',
                    // AssetMapper maps a directory under one name only, so the old stylesheet path gets its own.
                    $bundlePath . '/assets/compat' => FormWizardNames::OLD_ASSET_NAMESPACE,
                ],
            ],
        ]);
    }
};
