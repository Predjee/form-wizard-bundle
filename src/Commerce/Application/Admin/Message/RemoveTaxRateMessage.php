<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Message;

/**
 * Removes an administrator's VAT rate that has not taken effect yet (ADR 021). Handled on `sulu_message_bus`.
 *
 * @internal
 */
final readonly class RemoveTaxRateMessage
{
    public function __construct(
        public int $id,
    ) {
    }
}
