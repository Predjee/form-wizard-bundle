<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\FormWizardBundle\Shared\Domain\Money\Money;

/**
 * One line of an order, written once when the order is placed and never changed. Lines sharing a position form one
 * receipt line: a discount is split into a line per VAT rate. Amounts are cents in the order's currency; a discount
 * line has negative amounts. `taxRate` holds the VAT rate the receipt applied (`21`, `9`, `0`, `exempt`), or null
 * when the price had none.
 *
 * @api
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_order_lines')]
class OrderLine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(name: 'order_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    #[ORM\Column(name: 'discount_share_cents', type: 'integer')]
    private int $discountShareCents = 0;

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
        private int $unitPriceCents,
        #[ORM\Column(name: 'unit_price_includes_tax', type: 'boolean')]
        private bool $unitPriceIncludesTax,
        #[ORM\Column(name: 'net_cents', type: 'integer')]
        private int $netCents,
        #[ORM\Column(name: 'tax_cents', type: 'integer')]
        private int $taxCents,
        #[ORM\Column(name: 'gross_cents', type: 'integer')]
        private int $grossCents,
        #[ORM\Column(name: 'tax_rate', type: 'string', length: 10, nullable: true)]
        private ?string $taxRate = null,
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
    ) {
        if ($netCents + $taxCents !== $grossCents) {
            throw new \InvalidArgumentException('An order line\'s net and tax must add up to its gross amount.');
        }
        if ($quantity < 1) {
            throw new \InvalidArgumentException('An order line needs a quantity of at least one.');
        }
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
        $this->discountShareCents = $cents;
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
    public function getUnitPriceCents(): int
    {
        return $this->unitPriceCents;
    }

    public function isUnitPriceIncludingTax(): bool
    {
        return $this->unitPriceIncludesTax;
    }

    /**
     * The part of the order's discount that lowered this item, as a positive amount. The discount itself is on
     * the order's discount lines; this share only tells how it spreads over the items.
     */
    public function getDiscountShareCents(): int
    {
        return $this->discountShareCents;
    }

    public function getNetCents(): int
    {
        return $this->netCents;
    }

    public function getTaxCents(): int
    {
        return $this->taxCents;
    }

    public function getGrossCents(): int
    {
        return $this->grossCents;
    }

    public function getGross(): Money
    {
        return new Money($this->grossCents, $this->order->getCurrency());
    }

    public function getTaxRate(): ?string
    {
        return $this->taxRate;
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
}
