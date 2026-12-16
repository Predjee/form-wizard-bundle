<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

/**
 * A payment the provider started: its own reference, by which the webhook and the return page find the payment, and
 * the URL the customer pays at.
 *
 * @api
 */
final readonly class ProviderCheckout
{
    public function __construct(
        public string $reference,
        public string $checkoutUrl,
    ) {
        if (trim($reference) === '' || trim($checkoutUrl) === '') {
            throw new \InvalidArgumentException('A checkout needs the provider\'s reference and a checkout URL.');
        }
    }
}
