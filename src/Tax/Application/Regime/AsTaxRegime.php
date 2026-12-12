<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime;

/**
 * Registers a tax regime under an alias, e.g. `#[AsTaxRegime('uk_vat')]`. A regime with a higher priority is asked
 * first whether it supports the seller's country.
 *
 * @api
 * @experimental
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsTaxRegime
{
    public const string TAG = 'yiggle_hive.tax_regime';

    public function __construct(
        public string $alias,
        public int $priority = 0,
    ) {
    }
}
