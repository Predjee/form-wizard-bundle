<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Message;

/**
 * Takes back a payment an editor marked as received by mistake. Handled on `sulu_message_bus`.
 *
 * @internal
 */
final readonly class UndoOfflinePaymentMessage
{
    public function __construct(
        public string $submissionUuid,
    ) {
    }
}
