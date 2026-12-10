<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Order;

use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Ordering\Domain\Model\OrderLine;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineInterface;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineKind;

/**
 * Turns a receipt into order lines without recalculating anything: every amount comes from the receipt, so the
 * order equals what the customer saw to the cent. A receipt line with VAT under several tax decisions (a discount)
 * becomes a line per decision, plus one for the part without VAT; all share the receipt line's position.
 *
 * @internal
 */
final class OrderLineFactory
{
    private const string NO_RATE = '';

    /**
     * @return list<OrderLine>
     */
    public static function fromReceipt(ReceiptInterface $receipt): array
    {
        $lines = [];
        foreach (array_values($receipt->getLines()) as $position => $line) {
            array_push($lines, ...self::linesOf($position, $line));
        }
        self::shareDiscounts($lines);

        return $lines;
    }

    /**
     * @return list<OrderLine>
     */
    private static function linesOf(int $position, ReceiptLine $line): array
    {
        $pieces = [];
        $rest = $line->amountCents;
        foreach ($line->vatParts as $part) {
            $pieces[] = [$part->tax, $part->grossCents, $part->vatCents];
            $rest -= $part->grossCents;
        }
        if ($rest !== 0 || $pieces === []) {
            $pieces[] = [null, $rest, 0];
        }

        $kind = $line->isDiscount() ? OrderLineKind::Discount : OrderLineKind::Item;
        $single = \count($pieces) === 1;

        return array_map(static fn (array $piece): OrderLineInterface => new OrderLine(
            position: $position,
            kind: $kind,
            label: $line->label,
            quantity: $single ? $line->quantity : 1,
            unitPriceCents: $single ? $line->unitPriceCents() : $piece[1],
            unitPriceIncludesTax: $single ? $line->unitIncludesVat : true,
            netCents: $piece[1] - $piece[2],
            taxCents: $piece[2],
            grossCents: $piece[1],
            tax: $piece[0],
            description: $line->description,
            groupKey: $line->groupKey,
            groupTitle: $line->groupTitle,
            itemTitle: $line->itemTitle,
            sourceField: $line->sourceField,
            sourceKey: $line->sourceKey,
            sourceOption: $line->discountCode ?? $line->sourceOption,
            itemReference: $line->itemReference,
        ), $pieces);
    }

    /**
     * Spreads each discount line over the items under its tax decision, in proportion to their amounts; the last item of a
     * decision takes the rounding rest, so the shares add up to the discount exactly.
     *
     * @param list<OrderLine> $lines
     */
    private static function shareDiscounts(array $lines): void
    {
        $items = array_values(array_filter($lines, static fn (OrderLineInterface $line): bool => $line->getKind() === OrderLineKind::Item));
        $shares = array_fill(0, \count($items), 0);

        foreach ($lines as $discount) {
            if ($discount->getKind() !== OrderLineKind::Discount) {
                continue;
            }
            $rate = $discount->getTaxDecision()?->key() ?? self::NO_RATE;
            $atRate = array_filter($items, static fn (OrderLineInterface $item): bool => ($item->getTaxDecision()?->key() ?? self::NO_RATE) === $rate);
            $base = array_sum(array_map(static fn (OrderLineInterface $item): int => $item->getGrossCents(), $atRate));
            if ($base <= 0) {
                continue;
            }

            $amount = -$discount->getGrossCents();
            $assigned = 0;
            $last = array_key_last($atRate);
            foreach ($atRate as $index => $item) {
                $share = $index === $last ? $amount - $assigned : intdiv($amount * $item->getGrossCents() + intdiv($base, 2), $base);
                $assigned += $share;
                $shares[$index] += $share;
            }
        }

        foreach ($items as $index => $item) {
            $item->shareDiscount($shares[$index]);
        }
    }
}
