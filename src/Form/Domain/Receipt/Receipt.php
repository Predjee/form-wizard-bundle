<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Receipt;

use Symfony\Component\Validator\Constraints as Assert;
use Yiggle\Hive\Shared\Domain\Tax\TaxBreakdownRow;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxRowKind;

/**
 * @internal
 */
final readonly class Receipt implements ReceiptInterface
{
    public function __construct(
        /**
         * @var ReceiptLine[]
         */
        #[Assert\Valid]
        public array $lines,
        #[Assert\GreaterThanOrEqual(0)]
        public int $totalInMinor,
        public string $currency = 'EUR',
        public BuyerKind $buyer = BuyerKind::Consumer,
    ) {
    }

    #[\Override]
    public function getBuyer(): BuyerKind
    {
        return $this->buyer;
    }

    #[\Override]
    public function getCurrency(): string
    {
        return $this->currency;
    }

    #[\Override]
    public function hasVat(): bool
    {
        return $this->getVatBreakdown() !== [];
    }

    #[\Override]
    public function getVatBreakdown(): array
    {
        $rows = [];
        foreach ($this->lines as $line) {
            foreach ($line->vatParts as $part) {
                $key = TaxBreakdownRow::keyOf($part->tax);
                $rows[$key] = ($rows[$key] ?? TaxBreakdownRow::of($part->tax))->plus($part->netMinor(), $part->vatMinor, $part->grossMinor);
            }
        }

        return array_values($rows);
    }

    #[\Override]
    public function getTaxIncludedRows(): array
    {
        return array_values(array_filter($this->getVatBreakdown(), static fn (TaxBreakdownRow $row): bool => $row->showsToConsumer()));
    }

    #[\Override]
    public function notesReverseCharge(): bool
    {
        return array_any($this->getVatBreakdown(), static fn (TaxBreakdownRow $row): bool => $row->kind === TaxRowKind::ReverseCharge);
    }

    #[\Override]
    public function getVatMinor(): int
    {
        return array_sum(array_map(static fn (TaxBreakdownRow $row): int => $row->taxMinor, $this->getVatBreakdown()));
    }

    #[\Override]
    public function getSubtotalMinor(): int
    {
        return $this->totalInMinor - $this->getVatMinor();
    }

    #[\Override]
    public function getTaxName(): string
    {
        return ($this->getVatBreakdown()[0] ?? null)->taxName ?? TaxDecision::TAX;
    }

    public function getTotalMinor(): int
    {
        return $this->totalInMinor;
    }

    /**
     * @return ReceiptLine[]
     */
    public function getLines(): array
    {
        return $this->lines;
    }

    /**
     * @return ReceiptLine[]
     */
    public function getUngroupedLines(): array
    {
        return array_values(array_filter(
            $this->lines,
            static fn (ReceiptLine $line): bool => $line->groupKey === null,
        ));
    }

    /**
     * @return ReceiptGroup[]
     */
    public function getGroupedLines(): array
    {
        $groups = [];

        foreach ($this->lines as $line) {
            $gk = $line->groupKey;
            if ($gk === null) {
                continue;
            }

            $groups[$gk] ??= new ReceiptGroup(
                key: $gk,
                title: $line->groupTitle ?? $gk,
                items: [],
            );

            $it = $line->itemTitle ?? '-';
            $existingItems = $groups[$gk]->items;
            $itemIndex = array_find_key($existingItems, fn ($item): bool => $item->title === $it);

            if ($itemIndex === null) {
                $existingItems[] = new ReceiptGroupItem(title: $it, lines: [$line]);
            } else {
                $existingItems[$itemIndex] = new ReceiptGroupItem(
                    title: $it,
                    lines: [...$existingItems[$itemIndex]->lines, $line],
                );
            }

            $groups[$gk] = new ReceiptGroup(
                key: $groups[$gk]->key,
                title: $groups[$gk]->title,
                items: $existingItems,
            );
        }

        return array_values($groups);
    }

    public function isEmpty(): bool
    {
        return $this->lines === [];
    }

    public static function empty(): self
    {
        return new self([], 0);
    }
}
