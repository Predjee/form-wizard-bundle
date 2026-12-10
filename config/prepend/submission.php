<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

return static function (ContainerBuilder $builder): void {
    $builder->prependExtensionConfig('doctrine', [
        'orm' => [
            'mappings' => [
                'YiggleHiveBundleSubmission' => [
                    'is_bundle' => false,
                    'type' => 'attribute',
                    'dir' => \dirname(__DIR__, 2) . '/src/Submission/Domain/Model',
                    'prefix' => 'Yiggle\Hive\Submission\Domain\Model',
                ],
            ],
            'resolve_target_entities' => [
                SubmissionInterface::class => Submission::class,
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
                    'list' => 'hive_submissions_list',
                    'detail' => 'hive_submissions_detail',
                ],
            ],
        ],
    ]);
};
