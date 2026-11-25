<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Processing\Application\Admin\ProcessingAdminKeys;

return static function (ContainerBuilder $builder): void {
    if (! $builder->hasExtension('sulu_admin')) {
        return;
    }

    $builder->prependExtensionConfig('sulu_admin', [
        'resources' => [
            ProcessingAdminKeys::RESOURCE_KEY_FAILED_MESSAGES => [
                'routes' => [
                    'list' => 'fw_processing_failed_messages',
                    'detail' => 'fw_processing_failed_message',
                ],
            ],
            ProcessingAdminKeys::RESOURCE_KEY_UNCONFIRMED => [
                'routes' => [
                    'list' => 'fw_processing_unconfirmed',
                ],
            ],
        ],
    ]);
};
