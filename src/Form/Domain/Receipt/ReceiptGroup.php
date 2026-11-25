<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Receipt;

/**
 * @internal
 */
final readonly class ReceiptGroup
{
    /**
     * @param ReceiptGroupItem[] $items
     */
    public function __construct(
        public string $key,
        public string $title,
        public array $items,
    ) {
    }

    /**
     * Sum of the lines of the item with the given title; 0 when there is no such item.
     */
    public function itemTotalCents(string $itemTitle): int
    {
        foreach ($this->items as $item) {
            if ($item->title === $itemTitle) {
                return array_sum(array_map(static fn (ReceiptLine $line): int => $line->amountCents, $item->lines));
            }
        }

        return 0;
    }
}
