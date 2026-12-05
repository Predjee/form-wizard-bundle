<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Message;

/**
 * Refunds a selection of a submission's order. Only the selection and the dialog's idempotency key travel; the amount
 * is worked out on the server. Handled on `sulu_message_bus`.
 *
 * @internal
 */
final readonly class RefundOrderMessage
{
    /**
     * @param array<int, int>|null $quantities    quantity per order line id; null refunds everything that is left
     * @param bool                 $releasePlaces gives the places the submission holds to someone else once refunded
     */
    public function __construct(
        public string $submissionUuid,
        public string $idempotencyKey,
        public ?array $quantities = null,
        public bool $releasePlaces = false,
    ) {
    }
}
