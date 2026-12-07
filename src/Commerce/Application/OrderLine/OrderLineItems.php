<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\OrderLine;

use Yiggle\FormWizardBundle\Commerce\Application\Order\OrderReceipt;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Availability\SubmissionItemsInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * The items the stored order lines of a submission reserve, so a new payment attempt holds what was ordered even when
 * the cart has changed since.
 *
 * @internal
 */
final readonly class OrderLineItems implements SubmissionItemsInterface
{
    public function __construct(
        private OrderRepositoryInterface $orders,
    ) {
    }

    #[\Override]
    public function items(WizardSubmissionInterface $submission): array
    {
        $order = $this->orders->findBySubmission($submission);
        if ($order === null) {
            return [];
        }

        $items = [];
        foreach (OrderReceipt::of($order)->getLines() as $line) {
            if ($line->itemReference !== null && $line->quantity > 0) {
                $items[$line->itemReference] = ($items[$line->itemReference] ?? 0) + $line->quantity;
            }
        }

        return $items;
    }
}
