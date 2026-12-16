<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

/**
 * The reference is how the webhook and the return page find the payment.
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
