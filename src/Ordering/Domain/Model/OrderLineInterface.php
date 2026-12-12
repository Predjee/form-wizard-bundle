<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

use Yiggle\Hive\Shared\Domain\Money\Money;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;

/**
 * A line of an order as hosts read it. Its changes are the bundle's own and
 * `@internal`; only the bundle implements this interface, so a minor release may add methods.
 *
 * @api
 * @experimental
 * @use-only
 */
interface OrderLineInterface
{
    /**
     * @internal set while the order is placed, before the line is stored
     */
    public function shareDiscount(int $cents): void;

    public function getId(): ?int;

    public function getOrder(): OrderInterface;

    public function getPosition(): int;

    public function getKind(): OrderLineKind;

    public function getLabel(): string;

    public function getDescription(): ?string;

    public function getGroupKey(): ?string;

    public function getGroupTitle(): ?string;

    public function getItemTitle(): ?string;

    public function getQuantity(): int;

    /**
     * The unit price as the editor entered it; see isUnitPriceIncludingTax().
     */
    public function getUnitPriceMinor(): int;

    public function isUnitPriceIncludingTax(): bool;

    /**
     * The part of the order's discount that lowered this item, as a positive amount. The discount itself is on
     * the order's discount lines; this share only tells how it spreads over the items.
     */
    public function getDiscountShareMinor(): int;

    public function getNetMinor(): int;

    public function getTaxMinor(): int;

    public function getGrossMinor(): int;

    public function getGross(): Money;

    /**
     * The tax decided when the order was placed; null when the price had no tax category.
     */
    public function getTaxDecision(): ?TaxDecision;

    /**
     * The uuid of the form field the price came from; null for the form's fixed amount and for discounts.
     */
    public function getSourceField(): ?string;

    /**
     * The path of the sub-field inside a repeatable group (`group.field`), null for a field on a step.
     */
    public function getSourceKey(): ?string;

    /**
     * The chosen option's value, or the discount code on a discount line.
     */
    public function getSourceOption(): ?string;

    /**
     * The item the line reserves one unit of per quantity, through the host's availability.
     */
    public function getItemReference(): ?string;
}
