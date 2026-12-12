<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Repository;

use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Orders of placed submissions, one per submission at most.
 *
 * @api
 * @experimental
 * @use-only
 */
interface OrderRepositoryInterface
{
    /**
     * Persists a new order with its lines; the caller flushes (saving the submission flushes it too).
     *
     * @internal
     */
    public function add(OrderInterface $order): void;

    public function findBySubmission(SubmissionInterface $submission): ?OrderInterface;

    public function countByForm(string $formUuid): int;
}
