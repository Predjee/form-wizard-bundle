<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Domain\Repository;

use Yiggle\Hive\Commerce\Domain\Model\Order;
use Yiggle\Hive\Commerce\Domain\Model\Refund;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Refunds of orders.
 *
 * @internal
 */
interface RefundRepositoryInterface
{
    /**
     * @return list<Refund> oldest first
     */
    public function forOrder(Order $order): array;

    public function hasRefunded(WizardSubmissionInterface $submission): bool;

    /**
     * Returns the order's refund with this idempotency key, or stores the one `$create` builds. Both run while the
     * order is locked, so two requests at the same moment never refund the same money twice.
     *
     * @param \Closure(list<Refund>): Refund $create receives the order's earlier refunds, oldest first
     */
    public function reserve(Order $order, string $idempotencyKey, \Closure $create): Refund;

    /**
     * Stores the refund's new status together with the order's state.
     */
    public function save(Refund $refund): void;
}
