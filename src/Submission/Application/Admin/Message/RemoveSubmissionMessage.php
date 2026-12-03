<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin\Message;

/**
 * Deletes a submission; its uploaded files go after the flush. Handled on `sulu_message_bus`.
 *
 * @internal
 */
final readonly class RemoveSubmissionMessage
{
    public function __construct(
        public string $uuid,
    ) {
    }
}
