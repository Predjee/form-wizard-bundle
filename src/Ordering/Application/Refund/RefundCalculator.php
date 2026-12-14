<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Refund;

use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineInterface;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineKind;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Ordering\Domain\Model\RefundInterface;
use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Shared\Domain\Money\Money;

/**
 * Works out what a refund of a selection of an order's items sends back, from the stored order lines only.
 *
 * Each item is refunded at what the customer paid for it: its amount minus its share of the discount, with the VAT
 * lowered the same way. Units of a line are refunded at cumulative shares of that amount, so the units add up to the
 * line exactly; the refund that empties the order takes what is left of the total, so all refunds add up to what
 * was paid, to the cent.
 *
 * @phpstan-import-type RefundLine from Refund
 *
 * @internal
 */
final class RefundCalculator
{
    /**
     * @param list<RefundInterface>          $earlier   the order's earlier refunds; failed ones and those of extra payments are ignored
     * @param array<int, int>|null  $selection quantity per order line id; null refunds everything that is left
     *
     * @throws RefundNotPossible
     */
    public static function plan(OrderInterface $order, array $earlier, ?array $selection): RefundPlan
    {
        if (! $order->getState()->hasRefundableMoney()) {
            throw RefundNotPossible::because(RefundNotPossible::NOT_PAID);
        }

        $refunded = self::refundedQuantities($earlier);
        $items = self::items($order);
        $selection ??= array_map(static fn (array $item): int => $item['line']->getQuantity() - ($refunded[$item['id']] ?? 0), $items);

        $lines = self::lines($selection, $items, $refunded);
        if ($lines === []) {
            throw RefundNotPossible::because(RefundNotPossible::NOTHING_SELECTED);
        }

        $completes = true;
        foreach ($items as $id => $item) {
            $completes = $completes && ($refunded[$id] ?? 0) === $item['line']->getQuantity();
        }
        $earlierGross = self::earlierSum($earlier, 'grossMinor');
        $left = $order->getTotal()->minor - $earlierGross;
        if ($completes) {
            // Earlier refunds of an amount took money but no units, so the last refund takes what is open per line.
            $open = self::openAmounts($items, $earlier);
            foreach ($lines as $index => $line) {
                $lines[$index]['grossMinor'] = $open[$line['line']]['grossMinor'];
                $lines[$index]['taxMinor'] = $open[$line['line']]['taxMinor'];
            }
            $last = array_key_last($lines);
            $lines[$last]['grossMinor'] += $left - array_sum(array_column($lines, 'grossMinor'));
            $tax = array_sum(array_map(static fn (OrderLineInterface $line): int => $line->getTaxMinor(), $order->getLines()));
            $lines[$last]['taxMinor'] += $tax - self::earlierSum($earlier, 'taxMinor') - array_sum(array_column($lines, 'taxMinor'));
        }

        $amount = array_sum(array_column($lines, 'grossMinor'));
        if ($amount <= 0 || $amount > $left) {
            throw RefundNotPossible::because(RefundNotPossible::MORE_THAN_LEFT);
        }

        return new RefundPlan(new Money($amount, $order->getCurrency()), $lines, $completes);
    }

    /**
     * A refund of an amount rather than of items, such as a partial refund made at the payment provider. The amount
     * is spread over the items in proportion to what is left of each, VAT lowered the same way; no unit goes back,
     * so the lines carry quantity 0. An amount that covers what is left refunds everything.
     *
     * @param list<RefundInterface> $earlier the order's earlier refunds; failed ones and those of extra payments are ignored
     *
     * @throws RefundNotPossible
     */
    public static function planAmount(OrderInterface $order, array $earlier, int $amountMinor): RefundPlan
    {
        if (! $order->getState()->hasRefundableMoney()) {
            throw RefundNotPossible::because(RefundNotPossible::NOT_PAID);
        }
        $left = self::leftMinor($order, $earlier);
        if ($amountMinor <= 0 || $left <= 0) {
            throw RefundNotPossible::because(RefundNotPossible::NOTHING_SELECTED);
        }
        if ($amountMinor >= $left) {
            return self::plan($order, $earlier, null);
        }

        $open = array_filter(self::openAmounts(self::items($order), $earlier), static fn (array $item): bool => $item['grossMinor'] > 0);
        if ($open === []) {
            throw RefundNotPossible::because(RefundNotPossible::MORE_THAN_LEFT);
        }

        $base = array_sum(array_column($open, 'grossMinor'));
        $last = array_key_last($open);
        $lines = [];
        $assigned = 0;
        foreach ($open as $id => $item) {
            $gross = $id === $last ? $amountMinor - $assigned : self::proportion($amountMinor, $item['grossMinor'], $base);
            $assigned += $gross;
            if ($gross === 0) {
                continue;
            }
            $lines[] = [
                'line' => $id,
                'quantity' => 0,
                'grossMinor' => $gross,
                'taxMinor' => self::proportion($item['taxMinor'], $gross, $item['grossMinor']),
            ];
        }

        return new RefundPlan(new Money($amountMinor, $order->getCurrency()), $lines, false);
    }

    /**
     * What is left to refund of the order, counting pending refunds as gone.
     *
     * @param list<RefundInterface> $earlier
     */
    public static function leftMinor(OrderInterface $order, array $earlier): int
    {
        return $order->getTotal()->minor - self::earlierSum($earlier, 'grossMinor');
    }

    /**
     * The quantity per order line id the refunds take, failed ones left out.
     *
     * @param list<RefundInterface> $earlier
     *
     * @return array<int, int>
     */
    public static function refundedQuantities(array $earlier): array
    {
        $refunded = [];
        foreach (self::counted($earlier) as $refund) {
            foreach ($refund->getQuantities() as $line => $quantity) {
                $refunded[$line] = ($refunded[$line] ?? 0) + $quantity;
            }
        }

        return $refunded;
    }

    /**
     * The selected quantities as refund lines, at cumulative shares of what was paid.
     *
     * @param array<int, int> $selection
     * @param array<int, array{id: int, line: OrderLineInterface, grossMinor: int, taxMinor: int}> $items
     * @param array<int, int> $refunded the quantity refunded so far per line id; gains this refund's quantities
     *
     * @return list<array{line: int, quantity: int, grossMinor: int, taxMinor: int}>
     */
    private static function lines(array $selection, array $items, array &$refunded): array
    {
        $lines = [];
        foreach ($selection as $id => $quantity) {
            if ($quantity === 0) {
                continue;
            }
            $item = $items[$id] ?? throw RefundNotPossible::because(RefundNotPossible::UNKNOWN_LINE);
            $before = $refunded[$id] ?? 0;
            $total = $item['line']->getQuantity();
            if ($quantity < 0 || $before + $quantity > $total) {
                throw RefundNotPossible::because(RefundNotPossible::MORE_THAN_LEFT);
            }
            $lines[] = [
                'line' => $id,
                'quantity' => $quantity,
                'grossMinor' => self::share($item['grossMinor'], $before + $quantity, $total) - self::share($item['grossMinor'], $before, $total),
                'taxMinor' => self::share($item['taxMinor'], $before + $quantity, $total) - self::share($item['taxMinor'], $before, $total),
            ];
            $refunded[$id] = $before + $quantity;
        }

        return $lines;
    }

    /**
     * The order's items by id, with what the customer paid for each after the discount, gross and VAT.
     *
     * @return array<int, array{id: int, line: OrderLineInterface, grossMinor: int, taxMinor: int}>
     */
    private static function items(OrderInterface $order): array
    {
        $lines = [];
        foreach ($order->getLines() as $line) {
            $id = $line->getId();
            if ($line->getKind() === OrderLineKind::Item && $id !== null) {
                $lines[$id] = $line;
            }
        }
        $discounts = self::discountShares($order, $lines);

        $items = [];
        foreach ($lines as $id => $line) {
            $items[$id] = [
                'id' => $id,
                'line' => $line,
                'grossMinor' => $line->getGrossMinor() + ($discounts[$id]['grossMinor'] ?? 0),
                'taxMinor' => $line->getTaxMinor() + ($discounts[$id]['taxMinor'] ?? 0),
            ];
        }

        return $items;
    }

    /**
     * The discount lines spread over the items the way OrderLineFactory spread them: in proportion to the items
     * under the same tax decision, the last taking the rest. Amounts are negative.
     *
     * @param array<int, OrderLineInterface> $items
     *
     * @return array<int, array{grossMinor: int, taxMinor: int}>
     */
    private static function discountShares(OrderInterface $order, array $items): array
    {
        $shares = [];
        foreach ($order->getLines() as $discount) {
            if ($discount->getKind() !== OrderLineKind::Discount) {
                continue;
            }
            $key = $discount->getTaxDecision()?->key();
            $atRate = array_filter($items, static fn (OrderLineInterface $item): bool => $item->getTaxDecision()?->key() === $key);
            $base = array_sum(array_map(static fn (OrderLineInterface $item): int => $item->getGrossMinor(), $atRate));
            if ($base <= 0) {
                continue;
            }
            foreach ([
                'grossMinor' => $discount->getGrossMinor(),
                'taxMinor' => $discount->getTaxMinor(),
            ] as $amount => $total) {
                $assigned = 0;
                $last = array_key_last($atRate);
                foreach ($atRate as $id => $item) {
                    $share = $id === $last ? $total - $assigned : self::proportion($total, $item->getGrossMinor(), $base);
                    $assigned += $share;
                    $shares[$id] ??= [
                        'grossMinor' => 0,
                        'taxMinor' => 0,
                    ];
                    $shares[$id][$amount] += $share;
                }
            }
        }

        return $shares;
    }

    /**
     * Rounds half away from zero, like the discount split for positive amounts.
     */
    private static function proportion(int $total, int $part, int $base): int
    {
        $rounded = intdiv(abs($total) * $part + intdiv($base, 2), $base);

        return $total < 0 ? -$rounded : $rounded;
    }

    /**
     * What the customer paid per item minus what earlier refunds sent back for it.
     *
     * @param array<int, array{id: int, line: OrderLineInterface, grossMinor: int, taxMinor: int}> $items
     * @param list<RefundInterface> $earlier
     *
     * @return array<int, array{grossMinor: int, taxMinor: int}>
     */
    private static function openAmounts(array $items, array $earlier): array
    {
        $open = array_map(static fn (array $item): array => [
            'grossMinor' => $item['grossMinor'],
            'taxMinor' => $item['taxMinor'],
        ], $items);
        foreach (self::counted($earlier) as $refund) {
            foreach ($refund->getLines() as $line) {
                if (isset($open[$line['line']])) {
                    $open[$line['line']]['grossMinor'] -= $line['grossMinor'];
                    $open[$line['line']]['taxMinor'] -= $line['taxMinor'];
                }
            }
        }

        return $open;
    }

    /**
     * @param list<RefundInterface>                $earlier
     * @param 'grossMinor'|'taxMinor'     $amount
     */
    private static function earlierSum(array $earlier, string $amount): int
    {
        $sum = 0;
        foreach (self::counted($earlier) as $refund) {
            $sum += array_sum(array_column($refund->getLines(), $amount));
        }

        return $sum;
    }

    /**
     * @param list<RefundInterface> $refunds
     *
     * @return list<RefundInterface>
     */
    private static function counted(array $refunds): array
    {
        return array_values(array_filter(
            $refunds,
            static fn (RefundInterface $refund): bool => $refund->getStatus() !== RefundStatus::Failed && ! $refund->isOfExtraPayment(),
        ));
    }

    private static function share(int $cents, int $units, int $of): int
    {
        return intdiv($cents * $units, $of);
    }
}
