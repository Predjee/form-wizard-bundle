<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Message;

use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateInput;

/**
 * Creates a form from the admin editor. Handled on `sulu_message_bus`; the handler returns the new form.
 *
 * @internal
 */
final readonly class CreateWizardFormMessage
{
    /**
     * @param array<string, mixed> $payload the raw request, for the admin sections of other contexts
     */
    public function __construct(
        public WizardFormAggregateInput $input,
        public array $payload = [],
    ) {
    }
}
