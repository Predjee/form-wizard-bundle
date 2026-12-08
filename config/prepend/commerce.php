<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;

return static function (ContainerBuilder $builder): void {
    // Mapped even while the module is off, so switching it does not make schema tools drop the commerce tables
    // that the bundle migrations create.
    $builder->prependExtensionConfig('doctrine', [
        'orm' => [
            'mappings' => [
                'YiggleHiveBundleCommerce' => [
                    'is_bundle' => false,
                    'type' => 'attribute',
                    'dir' => \dirname(__DIR__, 2) . '/src/Commerce/Domain/Model',
                    'prefix' => 'Yiggle\Hive\Commerce\Domain\Model',
                ],
            ],
        ],
    ]);

    if ($builder->hasExtension('sulu_search')) {
        $builder->prependExtensionConfig('sulu_search', [
            'admin' => [
                'resources' => [
                    CommerceAdminKeys::RESOURCE_KEY_INVOICES => [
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
            CommerceAdminKeys::RESOURCE_KEY_DISCOUNTS => [
                'routes' => [
                    'list' => 'hive_discounts_list',
                    'detail' => 'hive_discounts_detail',
                ],
            ],
            CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_CODES => [
                'routes' => [
                    'list' => 'hive_discount_codes_list',
                    'detail' => 'hive_discount_codes_detail',
                ],
            ],
            CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_SERIES => [
                'routes' => [
                    'list' => 'hive_discount_code_series_list',
                    'detail' => 'hive_discount_code_series_detail',
                ],
            ],
            CommerceAdminKeys::RESOURCE_KEY_SHOP_SETTINGS => [
                'routes' => [
                    'detail' => 'hive_shop_settings_detail',
                ],
            ],
        ],
    ]);
};
