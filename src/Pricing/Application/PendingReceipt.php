<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application;

use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Vat\VatPart;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Types;
use Yiggle\Hive\Tax\Application\Regime\TaxLine;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;

/**
 * The lines of a receipt in their order, the taxed ones waiting until the whole sale is known, so the tax of every
 * line is decided in one quote. An item's own tax category comes before the field's, its own supply kind before the
 * form's; a price without a category carries no tax.
 *
 * @internal
 *
 * @phpstan-import-type Config from Types
 */
final class PendingReceipt
{
    /**
     * @var list<ReceiptLine|TaxedLine>
     */
    private array $lines = [];

    public function add(ReceiptLine $line): void
    {
        $this->lines[] = $line;
    }

    /**
     * @param Config $config the field's tax settings: its category and whether its prices exclude tax
     * @param \Closure(PricedAmount): ReceiptLine $line
     */
    public function addTaxed(int $cents, array $config, \Closure $line, ?TaxCategory $itemCategory = null, ?SupplyKind $itemSupplyKind = null): void
    {
        $category = $itemCategory ?? TaxCategory::fromConfig($config[TaxCategory::CONFIG_KEY] ?? null);
        if ($category === null) {
            $this->lines[] = $line(new PricedAmount($cents, [], true));

            return;
        }

        $includesTax = ($config[TaxCategory::PRICES_EXCLUDE_TAX_KEY] ?? false) !== true;
        $this->lines[] = new TaxedLine($cents, $category, $includesTax, $itemSupplyKind, $line);
    }

    public function price(TaxQuoter $taxes, TaxBuyer $buyer): ReceiptLines
    {
        $taxLines = [];
        foreach ($this->lines as $index => $line) {
            if ($line instanceof TaxedLine) {
                $taxLines[] = new TaxLine(self::key($index), $line->category, $line->supplyKind ?? $buyer->supplyKind, $line->minor, $line->includesTax);
            }
        }
        $quote = $taxLines === [] ? null : $taxes->quote($buyer->customer, $taxLines);

        $receipt = new ReceiptLines();
        foreach ($this->lines as $index => $line) {
            if ($line instanceof ReceiptLine) {
                $receipt->add($line);

                continue;
            }
            $part = VatPart::forLine($quote?->decisionFor(self::key($index)) ?? throw new \LogicException('A taxed line was not quoted.'), $line->minor, $line->includesTax);
            $receipt->add(($line->line)(new PricedAmount($part->grossMinor, [$part], $line->includesTax)));
        }

        return $receipt;
    }

    private static function key(int $index): string
    {
        return 'line-' . $index;
    }
}
