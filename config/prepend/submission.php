<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;

return static function (ContainerBuilder $builder): void {
    $builder->prependExtensionConfig('doctrine', [
        'orm' => [
            'mappings' => [
                'YiggleFormWizardBundleSubmission' => [
                    'is_bundle' => false,
                    'type' => 'attribute',
                    'dir' => \dirname(__DIR__, 2) . '/src/Submission/Domain/Model',
                    'prefix' => 'Yiggle\FormWizardBundle\Submission\Domain\Model',
                ],
            ],
        ],
    ]);

    if (! $builder->hasExtension('sulu_admin')) {
        return;
    }

    $builder->prependExtensionConfig('sulu_admin', [
        'resources' => [
            SubmissionAdminKeys::RESOURCE_KEY => [
                'routes' => [
                    'list' => 'fw_submissions_list',
                    'detail' => 'fw_submissions_detail',
                ],
            ],
        ],
    ]);
};
