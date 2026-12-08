<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;

return static function (ContainerBuilder $builder): void {
    $builder->prependExtensionConfig('doctrine', [
        'orm' => [
            'mappings' => [
                'YiggleHiveBundleForm' => [
                    'is_bundle' => false,
                    'type' => 'attribute',
                    'dir' => \dirname(__DIR__, 2) . '/src/Form/Domain/Model',
                    'prefix' => 'Yiggle\Hive\Form\Domain\Model',
                ],
            ],
            'resolve_target_entities' => [
                WizardStep::class => WizardStep::class,
                WizardField::class => WizardField::class,
                WizardStepField::class => WizardStepField::class,
            ],
        ],
    ]);

    if ($builder->hasExtension('sulu_search')) {
        $builder->prependExtensionConfig('sulu_search', [
            'admin' => [
                'resources' => [
                    FormAdminKeys::RESOURCE_KEY => [
                        'name' => 'yiggle_hive.form.forms',
                        'icon' => 'su-forms',
                        'route' => [
                            'name' => FormAdminKeys::EDIT_VIEW,
                            'resultToRoute' => [
                                'resourceId' => 'id',
                            ],
                        ],
                        'securityContext' => FormAdminPermissions::SECURITY_CONTEXT,
                    ],
                ],
            ],
        ]);
    }

    if (! $builder->hasExtension('sulu_admin')) {
        return;
    }

    $builder->prependExtensionConfig('sulu_admin', [
        'field_type_options' => [
            'selection' => [
                'wizard_selection' => [
                    'default_type' => 'list_overlay',
                    'resource_key' => FormAdminKeys::RESOURCE_KEY,
                    'types' => [
                        'list_overlay' => [
                            'adapter' => 'table',
                            'list_key' => FormAdminKeys::LIST_KEY,
                            'display_properties' => ['title'],
                            'icon' => 'su-forms',
                            'label' => 'yiggle_hive.commerce.discount_codes.forms_label',
                            'overlay_title' => 'yiggle_hive.select_form',
                        ],
                    ],
                ],
            ],
            'single_selection' => [
                'single_wizard_selection' => [
                    'default_type' => 'list_overlay',
                    'resource_key' => FormAdminKeys::RESOURCE_KEY,
                    'view' => [
                        'name' => FormAdminKeys::EDIT_VIEW,
                        'result_to_view' => [
                            'id' => 'id',
                            'title' => 'title',
                        ],
                    ],
                    'types' => [
                        'list_overlay' => [
                            'adapter' => 'table',
                            'list_key' => FormAdminKeys::LIST_KEY,
                            'display_properties' => ['title'],
                            'icon' => 'su-forms',
                            'overlay_title' => 'yiggle_hive.select_form',
                            'empty_text' => 'yiggle_hive.no_form_selected',
                        ],
                    ],
                ],
            ],
        ],
        'resources' => [
            FormAdminKeys::RESOURCE_KEY => [
                'routes' => [
                    'list' => 'hive_forms_list',
                    'detail' => 'hive_forms_detail',
                ],
                // Read by Sulu's permissions tab (ADR 006).
                'security_context' => FormAdminPermissions::SECURITY_CONTEXT,
                'security_class' => '%yiggle_hive.model.form.class%',
            ],
        ],
    ]);
};
