<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Message;

/**
 * @internal
 */
final readonly class UndoOfflinePaymentMessage
{
    public function __construct(
        public string $submissionUuid,
    ) {
    }
}
