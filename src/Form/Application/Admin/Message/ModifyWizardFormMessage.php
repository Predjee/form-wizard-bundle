<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Message;

use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateInput;

/**
 * Saves the admin editor over an existing form. Handled on `sulu_message_bus`; the handler returns the form.
 *
 * @internal
 */
final readonly class ModifyWizardFormMessage
{
    /**
     * @param array<string, mixed> $payload the raw request, for the admin sections of other contexts
     */
    public function __construct(
        public string $uuid,
        public WizardFormAggregateInput $input,
        public array $payload = [],
    ) {
    }
}
