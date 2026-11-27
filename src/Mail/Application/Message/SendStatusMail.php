<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Message;

/**
 * Sends one lifecycle status mail. Route it to an async transport.
 *
 * @api class name is stable for messenger routing (`framework.messenger.routing`); constructing or dispatching it is internal
 */
final readonly class SendStatusMail
{
    /**
     * @internal
     */
    public function __construct(
        public string $submissionUuid,
        public string $type,
    ) {
    }
}
