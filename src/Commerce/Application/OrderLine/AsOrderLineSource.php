<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\OrderLine;

/**
 * Registers an order line source under a key for the forms of one kind, e.g.
 * `#[AsOrderLineSource('cart', kind: 'checkout')]`. Order lines store the key, so it must not change once orders use
 * the source.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsOrderLineSource
{
    public const string TAG = 'yiggle_form_wizard.order_line_source';

    public function __construct(
        public string $key,
        public string $kind,
    ) {
    }
}
