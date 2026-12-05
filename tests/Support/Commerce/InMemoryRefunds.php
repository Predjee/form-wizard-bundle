<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Commerce;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\RefundStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\RefundRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

final class InMemoryRefunds implements RefundRepositoryInterface
{
    /**
     * @var list<Refund>
     */
    public array $refunds = [];

    #[\Override]
    public function forOrder(Order $order): array
    {
        return array_values(array_filter($this->refunds, static fn (Refund $refund): bool => $refund->getOrder() === $order));
    }

    #[\Override]
    public function hasRefunded(WizardSubmissionInterface $submission): bool
    {
        return array_any($this->refunds, fn (\Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund $refund): bool => $refund->getOrder()->getSubmission() === $submission && $refund->getStatus() === RefundStatus::Refunded);
    }

    #[\Override]
    public function reserve(Order $order, string $idempotencyKey, \Closure $create): Refund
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
    public function save(Refund $refund): void
    {
    }
}
