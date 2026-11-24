<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\FieldType;

/**
 * Registers a field type handler under its key, e.g. `#[AsWizardFieldType('rating')]`. The key is stored with the
 * submitted answers, so it must not change once forms use it.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsWizardFieldType
{
    public const string TAG = 'yiggle_form_wizard.field_type_handler';

    public function __construct(
        public string $key,
    ) {
    }
}
