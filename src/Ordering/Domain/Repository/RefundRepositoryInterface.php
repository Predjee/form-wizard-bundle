<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Repository;

use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Ordering\Domain\Model\RefundInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal
 */
interface RefundRepositoryInterface
{
    /**
     * @return list<RefundInterface> oldest first
     */
    public function forOrder(OrderInterface $order): array;

    public function hasRefunded(SubmissionInterface $submission): bool;

    /**
     * Returns the order's refund with this idempotency key, or stores the one `$create` builds. Both run while the
     * order is locked, so two requests at the same moment never refund the same money twice.
     *
     * @param \Closure(list<RefundInterface>): Refund $create receives the order's earlier refunds, oldest first
     */
    public function reserve(OrderInterface $order, string $idempotencyKey, \Closure $create): RefundInterface;

    /**
     * Stores the refund's new status together with the order's state.
     */
    public function save(RefundInterface $refund): void;
}
