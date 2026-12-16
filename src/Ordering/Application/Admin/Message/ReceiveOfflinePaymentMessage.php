<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Message;

/**
 * On the day the editor gives.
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
