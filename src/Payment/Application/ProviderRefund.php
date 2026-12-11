<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;

/**
 * The payment provider's answer to a refund: its own reference and where the refund stands.
 *
 * @api
 * @experimental
 */
final readonly class ProviderRefund
{
    public function __construct(
        public string $reference,
        public RefundStatus $status,
    ) {
        if ($reference === '') {
            throw new \InvalidArgumentException('A provider refund needs the provider\'s reference.');
        }
    }
}
