<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Message;

/**
 * Sends back in full a payment the submission's order does not keep. Handled on `sulu_message_bus`.
 *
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
