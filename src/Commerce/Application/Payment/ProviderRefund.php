<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Payment;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\RefundStatus;

/**
 * The payment provider's answer to a refund: its own reference and where the refund stands.
 *
 * @api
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
