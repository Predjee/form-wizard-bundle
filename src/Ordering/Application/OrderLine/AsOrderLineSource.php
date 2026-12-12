<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\OrderLine;

/**
 * Registers an order line source under a key for the forms of one kind, e.g.
 * `#[AsOrderLineSource('cart', kind: 'checkout')]`. Order lines store the key, so it must not change once orders use
 * the source.
 *
 * @api
 * @experimental
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsOrderLineSource
{
    public const string TAG = 'yiggle_hive.order_line_source';

    public function __construct(
        public string $key,
        public string $kind,
    ) {
    }
}
