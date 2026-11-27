<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Message;

/**
 * Processes a submitted wizard after the visitor finished it. Route it to an async transport.
 *
 * @api class name is stable for messenger routing (`framework.messenger.routing`); constructing or dispatching it is internal
 */
final class ProcessSubmission
{
    /**
     * @internal
     */
    public function __construct(
        public string $submissionUuid
    ) {
    }
}
