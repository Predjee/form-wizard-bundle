<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Message;

/**
 * Marks the order of a submission as paid in cash or by transfer, on the day the editor gives. Handled on
 * `sulu_message_bus`.
 *
 * @internal
 */
final readonly class ReceiveOfflinePaymentMessage
{
    public function __construct(
        public string $submissionUuid,
        public \DateTimeImmutable $receivedOn,
    ) {
    }
}
