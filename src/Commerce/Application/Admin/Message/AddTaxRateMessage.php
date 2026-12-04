<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Message;

/**
 * Adds a VAT rate for the seller's country from a date on (ADR 021). Handled on `sulu_message_bus`.
 *
 * @internal
 */
final readonly class AddTaxRateMessage
{
    /**
     * @param array<string, mixed> $data `category`, `rate` as a percentage and `validFrom` as Y-m-d
     */
    public function __construct(
        public array $data,
        public ?int $userId = null,
    ) {
    }
}
