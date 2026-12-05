<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;

return static function (ContainerBuilder $builder): void {
    // Mapped even while the module is off, so switching it does not make schema tools drop the commerce tables
    // that the bundle migrations create.
    $builder->prependExtensionConfig('doctrine', [
        'orm' => [
            'mappings' => [
                'YiggleFormWizardBundleCommerce' => [
                    'is_bundle' => false,
                    'type' => 'attribute',
                    'dir' => \dirname(__DIR__, 2) . '/src/Commerce/Domain/Model',
                    'prefix' => 'Yiggle\FormWizardBundle\Commerce\Domain\Model',
                ],
            ],
        ],
    ]);

    if ($builder->hasExtension('sulu_search')) {
        $builder->prependExtensionConfig('sulu_search', [
            'admin' => [
                'resources' => [
                    CommerceAdminKeys::RESOURCE_KEY_INVOICES => [
                        'name' => 'yiggle_form_wizard.commerce.invoice.search_resource',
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
            CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_CODES => [
                'routes' => [
                    'list' => 'fw_discount_codes_list',
                    'detail' => 'fw_discount_codes_detail',
                ],
            ],
            CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_SERIES => [
                'routes' => [
                    'list' => 'fw_discount_code_series_list',
                    'detail' => 'fw_discount_code_series_detail',
                ],
            ],
            CommerceAdminKeys::RESOURCE_KEY_SHOP_SETTINGS => [
                'routes' => [
                    'detail' => 'fw_shop_settings_detail',
                ],
            ],
        ],
    ]);
};
