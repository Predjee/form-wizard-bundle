<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application;

use Yiggle\Hive\Form\Domain\Receipt\BuyerKind;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Vat\VatPart;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Types;
use Yiggle\Hive\Tax\Application\Regime\TaxLine;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;

/**
 * The lines of a receipt in their order, the taxed ones waiting until the whole sale is known, so the tax of every
 * line is decided in one quote. An item's own tax category and supply kind come before the field's; a price without a
 * category carries no tax, one without a supply kind sells admission.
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
     * @param Config $config the field's tax settings: its category, what it sells and whether its prices exclude tax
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
        $kind = $itemSupplyKind ?? SupplyKind::fromConfig($config[SupplyKind::CONFIG_KEY] ?? null) ?? SupplyKind::Admission;
        $this->lines[] = new TaxedLine($cents, $category, $includesTax, $kind, $line);
    }

    /**
     * @param \Closure(): CustomerTaxProfile $customer read only when a line carries tax
     */
    public function price(TaxQuoter $taxes, \Closure $customer): ReceiptLines
    {
        $taxLines = [];
        foreach ($this->lines as $index => $line) {
            if ($line instanceof TaxedLine && $taxes->chargesTax()) {
                $taxLines[] = new TaxLine(self::key($index), $line->category, $line->supplyKind, $line->minor, $line->includesTax);
            }
        }
        $profile = $taxLines === [] ? null : $customer();
        $quote = $profile === null ? null : $taxes->quote($profile, $taxLines);

        $receipt = new ReceiptLines(BuyerKind::fromBusiness($profile->business ?? false));
        foreach ($this->lines as $index => $line) {
            if ($line instanceof ReceiptLine) {
                $receipt->add($line);

                continue;
            }
            if ($quote === null) {
                $receipt->add(($line->line)(new PricedAmount($line->minor, [], $line->includesTax)));

                continue;
            }
            $part = VatPart::forLine($quote->decisionFor(self::key($index)), $line->minor, $line->includesTax);
            $receipt->add(($line->line)(new PricedAmount($part->grossMinor, [$part], $line->includesTax)));
        }

        return $receipt;
    }

    private static function key(int $index): string
    {
        return 'line-' . $index;
    }
}
