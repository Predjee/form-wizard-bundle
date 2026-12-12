<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Message;

/**
 * Sends one lifecycle status mail. Route it to an async transport.
 *
 * @api class name is stable for messenger routing (`framework.messenger.routing`); constructing or dispatching it is internal
 */
final readonly class SendStatusMail
{
    /**
     * @param string|null $occurrence tells repeated mails of one type apart, such as the second refund; each is sent once
     *
     * @internal
     */
    public function __construct(
        public string $submissionUuid,
        public string $type,
        public ?string $occurrence = null,
    ) {
    }
}
