<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\Hive\Shared\Domain\Money\Money;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;

/**
 * One line of an order, written once when the order is placed and never changed. Lines sharing a position form one
 * receipt line: a discount is split into a line per tax decision. Amounts are cents in the order's currency; a
 * discount line has negative amounts. The tax decision is stored with the line, or absent when the price had no VAT
 * category, so a later rate change never alters it.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_order_lines')]
final class OrderLine implements OrderLineInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(name: 'order_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    #[ORM\Column(name: 'discount_share_cents', type: 'integer')]
    private int $discountShareMinor = 0;

    #[ORM\Column(name: 'tax_category', type: 'string', length: 20, nullable: true, enumType: TaxCategory::class)]
    private ?TaxCategory $taxCategory;

    #[ORM\Column(name: 'tax_rate_ppm', type: 'integer', nullable: true)]
    private ?int $taxRatePpm;

    #[ORM\Column(name: 'tax_jurisdiction', type: 'string', length: TaxJurisdiction::MAX_CODE_LENGTH, nullable: true)]
    private ?string $taxJurisdiction;

    #[ORM\Column(name: 'tax_scheme', type: 'string', length: 20, nullable: true, enumType: TaxScheme::class)]
    private ?TaxScheme $taxScheme;

    #[ORM\Column(name: 'supply_kind', type: 'string', length: 20, nullable: true, enumType: SupplyKind::class)]
    private ?SupplyKind $supplyKind;

    #[ORM\Column(name: 'tax_name', type: 'string', length: TaxDecision::MAX_NAME_LENGTH, nullable: true)]
    private ?string $taxName;

    /**
     * @internal lines are created from a receipt when an order is placed
     */
    public function __construct(
        #[ORM\Column(name: 'position', type: 'integer')]
        private int $position,
        #[ORM\Column(name: 'kind', length: 20, enumType: OrderLineKind::class)]
        private OrderLineKind $kind,
        #[ORM\Column(name: 'label', type: 'text')]
        private string $label,
        #[ORM\Column(name: 'quantity', type: 'integer')]
        private int $quantity,
        #[ORM\Column(name: 'unit_price_cents', type: 'integer')]
        private int $unitPriceMinor,
        #[ORM\Column(name: 'unit_price_includes_tax', type: 'boolean')]
        private bool $unitPriceIncludesTax,
        #[ORM\Column(name: 'net_cents', type: 'integer')]
        private int $netMinor,
        #[ORM\Column(name: 'tax_cents', type: 'integer')]
        private int $taxMinor,
        #[ORM\Column(name: 'gross_cents', type: 'integer')]
        private int $grossMinor,
        ?TaxDecision $tax = null,
        #[ORM\Column(name: 'description', type: 'text', nullable: true)]
        private ?string $description = null,
        #[ORM\Column(name: 'group_key', type: 'string', length: 255, nullable: true)]
        private ?string $groupKey = null,
        #[ORM\Column(name: 'group_title', type: 'text', nullable: true)]
        private ?string $groupTitle = null,
        #[ORM\Column(name: 'item_title', type: 'string', length: 255, nullable: true)]
        private ?string $itemTitle = null,
        #[ORM\Column(name: 'source_field', type: 'string', length: 36, nullable: true)]
        private ?string $sourceField = null,
        #[ORM\Column(name: 'source_key', type: 'string', length: 255, nullable: true)]
        private ?string $sourceKey = null,
        #[ORM\Column(name: 'source_option', type: 'string', length: 255, nullable: true)]
        private ?string $sourceOption = null,
        #[ORM\Column(name: 'item_reference', type: 'string', length: 255, nullable: true)]
        private ?string $itemReference = null,
    ) {
        if ($netMinor + $taxMinor !== $grossMinor) {
            throw new \InvalidArgumentException('An order line\'s net and tax must add up to its gross amount.');
        }
        if ($quantity < 1) {
            throw new \InvalidArgumentException('An order line needs a quantity of at least one.');
        }
        $this->taxCategory = $tax?->category;
        $this->taxRatePpm = $tax?->ratePpm;
        $this->taxJurisdiction = $tax?->jurisdiction->code();
        $this->taxScheme = $tax?->scheme;
        $this->taxName = $tax?->taxName;
        $this->supplyKind = $tax?->supplyKind;
    }

    /**
     * @internal called once by the order that holds the line
     */
    public function attachTo(Order $order): void
    {
        if (isset($this->order)) {
            throw new \LogicException('An order line belongs to one order.');
        }
        $this->order = $order;
    }

    /**
     * @internal set while the order is placed, before the line is stored
     */
    public function shareDiscount(int $cents): void
    {
        if (isset($this->order)) {
            throw new \LogicException('A stored order line never changes.');
        }
        $this->discountShareMinor = $cents;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getKind(): OrderLineKind
    {
        return $this->kind;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getGroupKey(): ?string
    {
        return $this->groupKey;
    }

    public function getGroupTitle(): ?string
    {
        return $this->groupTitle;
    }

    public function getItemTitle(): ?string
    {
        return $this->itemTitle;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    /**
     * The unit price as the editor entered it; see isUnitPriceIncludingTax().
     */
    public function getUnitPriceMinor(): int
    {
        return $this->unitPriceMinor;
    }

    public function isUnitPriceIncludingTax(): bool
    {
        return $this->unitPriceIncludesTax;
    }

    /**
     * The part of the order's discount that lowered this item, as a positive amount. The discount itself is on
     * the order's discount lines; this share only tells how it spreads over the items.
     */
    public function getDiscountShareMinor(): int
    {
        return $this->discountShareMinor;
    }

    public function getNetMinor(): int
    {
        return $this->netMinor;
    }

    public function getTaxMinor(): int
    {
        return $this->taxMinor;
    }

    public function getGrossMinor(): int
    {
        return $this->grossMinor;
    }

    public function getGross(): Money
    {
        return new Money($this->grossMinor, $this->order->getCurrency());
    }

    /**
     * The tax decided when the order was placed; null when the price had no tax category.
     */
    public function getTaxDecision(): ?TaxDecision
    {
        if ($this->taxCategory === null || $this->taxRatePpm === null || $this->taxJurisdiction === null || $this->taxScheme === null || $this->taxName === null) {
            return null;
        }

        return new TaxDecision($this->taxCategory, $this->taxRatePpm, TaxJurisdiction::fromCode($this->taxJurisdiction), $this->taxScheme, $this->supplyKind, $this->taxName);
    }

    /**
     * The uuid of the form field the price came from; null for the form's fixed amount and for discounts.
     */
    public function getSourceField(): ?string
    {
        return $this->sourceField;
    }

    /**
     * The path of the sub-field inside a repeatable group (`group.field`), null for a field on a step.
     */
    public function getSourceKey(): ?string
    {
        return $this->sourceKey;
    }

    /**
     * The chosen option's value, or the discount code on a discount line.
     */
    public function getSourceOption(): ?string
    {
        return $this->sourceOption;
    }

    /**
     * The item the line reserves one unit of per quantity, through the host's availability.
     */
    public function getItemReference(): ?string
    {
        return $this->itemReference;
    }
}
