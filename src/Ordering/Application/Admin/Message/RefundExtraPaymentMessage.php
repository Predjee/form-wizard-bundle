<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Message;

/**
 * @internal
 */
final readonly class RefundExtraPaymentMessage
{
    public function __construct(
        public string $submissionUuid,
        public string $paymentId,
        public string $idempotencyKey,
    ) {
    }
}
