<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Application\Admin;

/**
 * Records admin actions on the background processing in the activity log (ADR 004).
 *
 * @internal
 */
interface ProcessingActivityLogInterface
{
    public function failedMessageRemoved(string $messageId): void;
}
