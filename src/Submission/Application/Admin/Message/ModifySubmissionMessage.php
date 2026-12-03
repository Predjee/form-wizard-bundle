<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin\Message;

/**
 * Saves the admin's handled flag and internal note on a submission. Handled on `sulu_message_bus`; the handler
 * returns the submission.
 *
 * @internal
 */
final readonly class ModifySubmissionMessage
{
    public function __construct(
        public string $uuid,
        public bool $handled,
        public ?string $internalNote,
    ) {
    }
}
