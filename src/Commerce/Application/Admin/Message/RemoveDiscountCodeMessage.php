<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Message;

/**
 * Removes a discount code. Handled on `sulu_message_bus`.
 *
 * @internal
 */
final readonly class RemoveDiscountCodeMessage
{
    public function __construct(
        public string $uuid,
    ) {
    }
}
