<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Kind;

/**
 * Registers a form kind under a key, e.g. `#[AsFormKind('checkout')]`. Forms store the key, so it must not change once
 * forms of the kind exist.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsFormKind
{
    public const string TAG = 'yiggle_form_wizard.form_kind';

    public function __construct(
        public string $key,
    ) {
    }
}
