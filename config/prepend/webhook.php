<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;

return static function (ContainerBuilder $builder): void {
    $builder->prependExtensionConfig('doctrine', [
        'orm' => [
            'mappings' => [
                'YiggleFormWizardBundleWebhook' => [
                    'is_bundle' => false,
                    'type' => 'attribute',
                    'dir' => \dirname(__DIR__, 2) . '/src/Webhook/Domain/Model',
                    'prefix' => 'Yiggle\FormWizardBundle\Webhook\Domain\Model',
                ],
            ],
        ],
    ]);

    if (! $builder->hasExtension('sulu_admin')) {
        return;
    }

    $builder->prependExtensionConfig('sulu_admin', [
        'resources' => [
            FormWizardKeys::RESOURCE_KEY_WEBHOOK_ATTEMPTS => [
                'routes' => [
                    'list' => 'fw_webhook_attempts_list',
                ],
            ],
        ],
    ]);
};
