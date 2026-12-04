<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Order;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\FormWizardBundle\Submission\Application\Receipt\StoredReceiptsInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Keeps a placed submission's receipt as its order (ADR 019). Forms without prices place no order.
 *
 * @internal
 */
final readonly class OrderBook implements StoredReceiptsInterface
{
    public function __construct(
        private OrderRepositoryInterface $orders,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    #[\Override]
    public function store(WizardSubmissionInterface $submission, WizardReceiptInterface $receipt): void
    {
        if ($receipt->isEmpty()) {
            return;
        }

        $lines = OrderLineFactory::fromReceipt($receipt);
        if ($lines === []) {
            return;
        }
        $order = new Order($submission, $receipt->getCurrency(), $lines, $this->clock->now());
        if ($order->getTotal()->cents !== $receipt->getTotalCents()) {
            throw new \LogicException(\sprintf('The order lines add up to %d, the receipt to %d.', $order->getTotal()->cents, $receipt->getTotalCents()));
        }

        $this->orders->add($order);
    }

    #[\Override]
    public function find(WizardSubmissionInterface $submission): ?WizardReceiptInterface
    {
        $order = $this->orders->findBySubmission($submission);

        return $order === null ? null : OrderReceipt::of($order);
    }

    #[\Override]
    public function countForForm(string $formUuid): int
    {
        return $this->orders->countByForm($formUuid);
    }
}
