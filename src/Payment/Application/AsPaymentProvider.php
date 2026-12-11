<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

/**
 * Registers a payment provider under its alias, e.g. `#[AsPaymentProvider('stripe')]`. The alias is part of the
 * webhook URL and stored with each payment, so it must not change once payments use it.
 *
 * @api
 * @experimental
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsPaymentProvider
{
    public const string TAG = 'yiggle_hive.payment_provider';

    public function __construct(
        public string $alias,
    ) {
    }
}
