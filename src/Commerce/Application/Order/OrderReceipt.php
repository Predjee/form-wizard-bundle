<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Order;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLine;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLineKind;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;
use Yiggle\FormWizardBundle\Form\Domain\Vat\VatPart;
use Yiggle\FormWizardBundle\Form\Domain\Vat\VatRate;

/**
 * The receipt an order was placed with, rebuilt from its stored lines: lines sharing a position are one receipt line.
 *
 * @internal
 */
final class OrderReceipt
{
    public static function of(Order $order): WizardReceipt
    {
        $positions = [];
        foreach ($order->getLines() as $line) {
            $positions[$line->getPosition()][] = $line;
        }
        ksort($positions);

        return new WizardReceipt(
            array_values(array_map(self::receiptLine(...), $positions)),
            $order->getTotal()->cents,
            $order->getCurrency(),
        );
    }

    /**
     * @param non-empty-list<OrderLine> $lines
     */
    private static function receiptLine(array $lines): ReceiptLine
    {
        $first = $lines[0];
        $vatParts = [];
        foreach ($lines as $line) {
            $rate = $line->getTaxRate() === null ? null : VatRate::tryFrom($line->getTaxRate());
            if ($rate !== null) {
                $vatParts[] = new VatPart($rate, $line->getGrossCents(), $line->getTaxCents());
            }
        }
        $discount = $first->getKind() === OrderLineKind::Discount;

        return new ReceiptLine(
            label: $first->getLabel(),
            amountCents: array_sum(array_map(static fn (OrderLine $line): int => $line->getGrossCents(), $lines)),
            description: $first->getDescription(),
            groupKey: $first->getGroupKey(),
            groupTitle: $first->getGroupTitle(),
            itemTitle: $first->getItemTitle(),
            vatParts: $vatParts,
            quantity: $discount ? 1 : $first->getQuantity(),
            unitCents: $discount ? null : $first->getUnitPriceCents(),
            unitIncludesVat: $first->isUnitPriceIncludingTax(),
            sourceField: $first->getSourceField(),
            sourceKey: $first->getSourceKey(),
            sourceOption: $discount ? null : $first->getSourceOption(),
            discountCode: $discount ? $first->getSourceOption() : null,
        );
    }
}
