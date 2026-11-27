<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Message;

/**
 * Saves the admin's data over an existing discount code. Handled on `sulu_message_bus`; the handler returns the code.
 *
 * @internal
 */
final readonly class ModifyDiscountCodeMessage
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public string $uuid,
        public array $data,
    ) {
    }
}
