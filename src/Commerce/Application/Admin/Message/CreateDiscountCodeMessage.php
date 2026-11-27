<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Message;

/**
 * Creates a discount code from the admin. Handled on `sulu_message_bus`; the handler returns the new code.
 *
 * @internal
 */
final readonly class CreateDiscountCodeMessage
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public array $data,
    ) {
    }
}
