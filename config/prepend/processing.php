<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;

return static function (ContainerBuilder $builder): void {
    if (! $builder->hasExtension('sulu_admin')) {
        return;
    }

    $builder->prependExtensionConfig('sulu_admin', [
        'resources' => [
            FormWizardKeys::RESOURCE_KEY_FAILED_MESSAGES => [
                'routes' => [
                    'list' => 'fw_processing_failed_messages',
                    'detail' => 'fw_processing_failed_message',
                ],
            ],
            FormWizardKeys::RESOURCE_KEY_UNCONFIRMED => [
                'routes' => [
                    'list' => 'fw_processing_unconfirmed',
                ],
            ],
        ],
    ]);
};
