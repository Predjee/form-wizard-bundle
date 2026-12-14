<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application;

use Yiggle\Hive\Form\Domain\Receipt\BuyerKind;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;

/**
 * The lines of one receipt while it is built, the total they add up to, and who it is for.
 *
 * @internal
 */
final class ReceiptLines
{
    /**
     * @var list<ReceiptLine>
     */
    private array $lines = [];

    private int $totalMinor = 0;

    /**
     * @param BuyerKind $buyer as the customer's answers decide it; a receipt without tax never reads them
     */
    public function __construct(
        public readonly BuyerKind $buyer = BuyerKind::Consumer,
    ) {
    }

    public function add(ReceiptLine $line): void
    {
        $this->lines[] = $line;
        $this->totalMinor += $line->amountMinor;
    }

    /**
     * @return list<ReceiptLine>
     */
    public function lines(): array
    {
        return $this->lines;
    }

    public function totalMinor(): int
    {
        return $this->totalMinor;
    }
}
