<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Discount\Application\Admin\DiscountAdminKeys;

return static function (ContainerBuilder $builder): void {
    // Mapped even while commerce is off, so switching it does not make schema tools drop the tables that the bundle
    // migrations create.
    $builder->prependExtensionConfig('doctrine', [
        'orm' => [
            'mappings' => [
                'YiggleHiveBundleDiscount' => [
                    'is_bundle' => false,
                    'type' => 'attribute',
                    'dir' => \dirname(__DIR__, 2) . '/src/Discount/Domain/Model',
                    'prefix' => 'Yiggle\Hive\Discount\Domain\Model',
                ],
            ],
        ],
    ]);

    if (! $builder->hasExtension('sulu_admin')) {
        return;
    }

    $builder->prependExtensionConfig('sulu_admin', [
        'resources' => [
            DiscountAdminKeys::RESOURCE_KEY_DISCOUNTS => [
                'routes' => [
                    'list' => 'hive_discounts_list',
                    'detail' => 'hive_discounts_detail',
                ],
            ],
            DiscountAdminKeys::RESOURCE_KEY_DISCOUNT_CODES => [
                'routes' => [
                    'list' => 'hive_discount_codes_list',
                    'detail' => 'hive_discount_codes_detail',
                ],
            ],
            DiscountAdminKeys::RESOURCE_KEY_DISCOUNT_SERIES => [
                'routes' => [
                    'list' => 'hive_discount_code_series_list',
                    'detail' => 'hive_discount_code_series_detail',
                ],
            ],
        ],
    ]);
};
