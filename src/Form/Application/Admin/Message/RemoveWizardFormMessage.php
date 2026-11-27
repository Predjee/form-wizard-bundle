<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Message;

/**
 * Removes a form. Handled on `sulu_message_bus`; removing an unknown form is a no-op.
 *
 * @internal
 */
final readonly class RemoveWizardFormMessage
{
    public function __construct(
        public string $uuid,
    ) {
    }
}
