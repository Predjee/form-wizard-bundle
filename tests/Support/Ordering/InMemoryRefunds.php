<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Ordering;

use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Ordering\Domain\Model\RefundInterface;
use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Ordering\Domain\Repository\RefundRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

final class InMemoryRefunds implements RefundRepositoryInterface
{
    /**
     * @var list<Refund>
     */
    public array $refunds = [];

    #[\Override]
    public function forOrder(OrderInterface $order): array
    {
        return array_values(array_filter($this->refunds, static fn (Refund $refund): bool => $refund->getOrder() === $order));
    }

    #[\Override]
    public function hasRefunded(SubmissionInterface $submission): bool
    {
        return array_any($this->refunds, fn (\Yiggle\Hive\Ordering\Domain\Model\Refund $refund): bool => $refund->getOrder()->getSubmission() === $submission && $refund->getStatus() === RefundStatus::Refunded);
    }

    #[\Override]
    public function reserve(OrderInterface $order, string $idempotencyKey, \Closure $create): RefundInterface
    {
        $earlier = $this->forOrder($order);
        foreach ($earlier as $refund) {
            if ($refund->getIdempotencyKey() === $idempotencyKey) {
                return $refund;
            }
        }

        $refund = $create($earlier);
        $this->refunds[] = $refund;

        return $refund;
    }

    #[\Override]
    public function save(RefundInterface $refund): void
    {
    }
}
