<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;

return static function (ContainerBuilder $builder): void {
    $builder->prependExtensionConfig('doctrine', [
        'orm' => [
            'mappings' => [
                'YiggleFormWizardBundleForm' => [
                    'is_bundle' => false,
                    'type' => 'attribute',
                    'dir' => \dirname(__DIR__, 2) . '/src/Form/Domain/Model',
                    'prefix' => 'Yiggle\FormWizardBundle\Form\Domain\Model',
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
                        'name' => 'yiggle_form_wizard.form.forms',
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
                            'label' => 'yiggle_form_wizard.commerce.discount_codes.forms_label',
                            'overlay_title' => 'yiggle_form_wizard.select_form',
                        ],
                    ],
                ],
            ],
            'single_selection' => [
                'single_wizard_selection' => [
                    'default_type' => 'list_overlay',
                    'resource_key' => FormAdminKeys::RESOURCE_KEY,
                    'view' => [
                        'name' => 'fw_forms_list',
                        'result_to_view' => [
                            'id' => 'id',
                            'title' => 'title',
                        ],
                    ],
                    'types' => [
                        'list_overlay' => [
                            'adapter' => 'table',
                            'list_key' => 'fw_forms_list',
                            'display_properties' => ['title'],
                            'icon' => 'su-forms',
                            'overlay_title' => 'yiggle_form_wizard.select_form',
                            'empty_text' => 'yiggle_form_wizard.no_form_selected',
                        ],
                    ],
                ],
            ],
        ],
        'resources' => [
            FormAdminKeys::RESOURCE_KEY => [
                'routes' => [
                    'list' => 'fw_forms_list',
                    'detail' => 'fw_forms_detail',
                ],
                // Read by Sulu's permissions tab (ADR 006).
                'security_context' => FormAdminPermissions::SECURITY_CONTEXT,
                'security_class' => '%yiggle_form_wizard.model.form.class%',
            ],
        ],
    ]);
};
