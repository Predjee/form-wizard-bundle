<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Order;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Repository\OrderStoreInterface;
use Yiggle\Hive\Submission\Application\Receipt\StoredReceiptsInterface;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Tax\Application\CustomerTaxProfileReader;
use Yiggle\Hive\Tax\Application\FormSales;

/**
 * Keeps a placed submission's receipt as its order, with the customer tax profile its VAT was decided on and the
 * billing details its invoice is made out to.
 * Forms without prices place no order.
 *
 * @internal
 */
final readonly class OrderBook implements StoredReceiptsInterface
{
    public function __construct(
        private OrderStoreInterface $orders,
        private FormSales $sales,
        private ConditionEvaluatorInterface $conditions,
        private OrdersOfSubmissionsInterface $ordersOfSubmissions,
        private CustomerTaxProfileReader $customers = new CustomerTaxProfileReader(),
        private BillingDetailsReader $billing = new BillingDetailsReader(),
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    #[\Override]
    public function store(SubmissionInterface $submission, ReceiptInterface $receipt): void
    {
        if ($receipt->isEmpty()) {
            return;
        }

        $lines = OrderLineFactory::fromReceipt($receipt);
        if ($lines === []) {
            return;
        }
        $form = $submission->getForm();
        $data = $this->conditions->visibleFields($form, $submission->getData())->filter($submission->getData());
        $customer = $this->customers->read($form, $this->sales->of($form), $data);
        $billing = $this->billing->read($form, $data, $customer->business);
        $order = new Order(Submission::of($submission), $receipt->getCurrency(), $lines, $this->clock->now(), customer: $customer, billing: $billing);
        if ($order->getTotal()->minor !== $receipt->getTotalMinor()) {
            throw new \LogicException(\sprintf('The order lines add up to %d, the receipt to %d.', $order->getTotal()->minor, $receipt->getTotalMinor()));
        }

        $this->orders->add($order);
    }

    #[\Override]
    public function find(SubmissionInterface $submission): ?ReceiptInterface
    {
        $order = $this->orders->findBySubmission($submission);

        return $order === null ? null : OrderReceipt::of($order);
    }

    #[\Override]
    public function findAll(array $submissions): array
    {
        $orders = $this->ordersOfSubmissions->ordersOf(array_map(
            static fn (SubmissionInterface $submission): string => $submission->getUuid(),
            $submissions,
        ));

        return array_map(OrderReceipt::of(...), $orders);
    }

    #[\Override]
    public function countForForm(string $formUuid): int
    {
        return $this->orders->countByForm($formUuid);
    }
}
