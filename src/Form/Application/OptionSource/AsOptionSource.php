<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\OptionSource;

/**
 * Registers an option source under a key, e.g. `#[AsOptionSource('workshops')]`. Fields store the key, so it must
 * not change once fields use the source.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsOptionSource
{
    public const string TAG = 'yiggle_form_wizard.option_source';

    public function __construct(
        public string $key,
    ) {
    }
}
