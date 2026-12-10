<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Ordering\Application\Admin\OrderingAdminKeys;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;

return static function (ContainerBuilder $builder): void {
    // Mapped even while commerce is off, so switching it does not make schema tools drop the tables that the bundle
    // migrations create.
    $builder->prependExtensionConfig('doctrine', [
        'orm' => [
            'mappings' => [
                'YiggleHiveBundleOrdering' => [
                    'is_bundle' => false,
                    'type' => 'attribute',
                    'dir' => \dirname(__DIR__, 2) . '/src/Ordering/Domain/Model',
                    'prefix' => 'Yiggle\Hive\Ordering\Domain\Model',
                ],
            ],
        ],
    ]);

    if ($builder->hasExtension('sulu_search')) {
        $builder->prependExtensionConfig('sulu_search', [
            'admin' => [
                'resources' => [
                    OrderingAdminKeys::RESOURCE_KEY_INVOICES => [
                        'name' => 'yiggle_hive.commerce.invoice.search_resource',
                        'icon' => 'su-euro',
                        'route' => [
                            'name' => SubmissionAdminKeys::INBOX_VIEW,
                            'resultToRoute' => [
                                'metadata.formId' => 'id',
                                'metadata.submissionId' => 'submission',
                            ],
                        ],
                        'securityContext' => SubmissionAdminKeys::SECURITY_CONTEXT,
                    ],
                ],
            ],
        ]);
    }

    if (! $builder->hasExtension('sulu_admin')) {
        return;
    }

    $builder->prependExtensionConfig('sulu_admin', [
        'resources' => [
            OrderingAdminKeys::RESOURCE_KEY_SHOP_SETTINGS => [
                'routes' => [
                    'detail' => 'hive_shop_settings_detail',
                ],
            ],
        ],
    ]);
};
