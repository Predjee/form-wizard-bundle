<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application;

use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;

/**
 * The lines of one receipt while it is built, and the total they add up to.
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
