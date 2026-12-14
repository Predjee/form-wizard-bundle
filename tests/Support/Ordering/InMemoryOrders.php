<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Ordering;

use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Repository\OrderStoreInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

final class InMemoryOrders implements OrderStoreInterface
{
    /**
     * @var array<string, OrderInterface>
     */
    private array $orders = [];

    #[\Override]
    public function add(Order $order): void
    {
        $this->orders[$order->getSubmission()->getUuid()] = $order;
    }

    #[\Override]
    public function exclusively(Order $order, \Closure $change): mixed
    {
        return $change($order);
    }

    #[\Override]
    public function findBySubmission(SubmissionInterface $submission): ?OrderInterface
    {
        return $this->orders[$submission->getUuid()] ?? null;
    }

    #[\Override]
    public function countByForm(string $formUuid): int
    {
        return \count(array_filter(
            $this->orders,
            static fn (OrderInterface $order): bool => $order->getSubmission()->getForm()->getUuid() === $formUuid,
        ));
    }
}
