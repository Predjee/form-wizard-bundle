<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Commerce;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

final class InMemoryOrders implements OrderRepositoryInterface
{
    /**
     * @var array<string, Order>
     */
    private array $orders = [];

    #[\Override]
    public function add(Order $order): void
    {
        $this->orders[$order->getSubmission()->getUuid()] = $order;
    }

    #[\Override]
    public function findBySubmission(WizardSubmissionInterface $submission): ?Order
    {
        return $this->orders[$submission->getUuid()] ?? null;
    }

    #[\Override]
    public function countByForm(string $formUuid): int
    {
        return \count(array_filter(
            $this->orders,
            static fn (Order $order): bool => $order->getSubmission()->getForm()->getUuid() === $formUuid,
        ));
    }
}
