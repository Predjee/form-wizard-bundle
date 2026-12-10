<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;

/**
 * An issued invoice or credit note. It stores a snapshot of the seller, the customer, the lines and the VAT per rate
 * and scheme, summed from the stored order lines, so it never changes after it is issued, not even when the order,
 * the shop settings or the order's submission change or go away.
 *
 * @phpstan-type Seller array{
 *     companyName: ?string,
 *     address: ?string,
 *     postalCode: ?string,
 *     city: ?string,
 *     country: string,
 *     vatNumber: ?string,
 *     chamberOfCommerceNumber: ?string,
 *     iban: ?string,
 *     email: ?string,
 *     chargesVat: bool,
 * }
 * @phpstan-type Customer array{country: ?string, business: bool, companyName: ?string, vatNumber: ?string}
 * @phpstan-type Tax array{category: string, ratePpm: int, jurisdiction: string, scheme: string, supplyKind?: string|null}
 * @phpstan-type Line array{
 *     kind: string,
 *     label: string,
 *     quantity: int,
 *     unitPriceCents: int,
 *     unitPriceIncludesTax: bool,
 *     netCents: int,
 *     taxCents: int,
 *     grossCents: int,
 *     tax: ?Tax,
 * }
 * @phpstan-type TaxRow array{ratePpm: int, scheme: string, jurisdiction: string, netCents: int, taxCents: int, grossCents: int}
 *
 * @api
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_invoices')]
#[ORM\UniqueConstraint(name: 'hive_invoices_number', columns: ['number'])]
#[ORM\UniqueConstraint(name: 'hive_invoices_order_issue', columns: ['order_id', 'issue_key'])]
final class Invoice
{
    public const string SERIES = 'default';

    /**
     * The issue key of an order's invoice; credit notes carry the key of the refund they document.
     */
    public const string INVOICE_KEY = 'invoice';

    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'string', length: 36)]
    private string $id;

    /**
     * @param Seller       $seller
     * @param Customer     $customer
     * @param list<Line>   $lines
     * @param list<TaxRow> $vatBreakdown
     */
    private function __construct(
        #[ORM\Column(name: 'type', length: 20, enumType: InvoiceType::class)]
        private InvoiceType $type,
        #[ORM\Column(name: 'number', type: 'string', length: 32)]
        private string $number,
        // Kept when the order is deleted: invoices outlive the answers they were issued for.
        #[ORM\ManyToOne(targetEntity: Order::class)]
        #[ORM\JoinColumn(name: 'order_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
        private ?Order $order,
        #[ORM\Column(name: 'issue_key', type: 'string', length: 64)]
        private string $issueKey,
        #[ORM\Column(name: 'issued_at', type: 'datetime_immutable')]
        private \DateTimeImmutable $issuedAt,
        #[ORM\Column(name: 'currency', type: 'string', length: 3)]
        private string $currency,
        #[ORM\Column(name: 'net_cents', type: 'integer')]
        private int $netCents,
        #[ORM\Column(name: 'tax_cents', type: 'integer')]
        private int $taxCents,
        #[ORM\Column(name: 'total_cents', type: 'integer')]
        private int $totalCents,
        #[ORM\Column(name: 'seller', type: 'json')]
        private array $seller,
        #[ORM\Column(name: 'customer', type: 'json')]
        private array $customer,
        #[ORM\Column(name: 'line_items', type: 'json')]
        private array $lines,
        #[ORM\Column(name: 'vat_breakdown', type: 'json')]
        private array $vatBreakdown,
        #[ORM\Column(name: 'credited_invoice_number', type: 'string', length: 32, nullable: true)]
        private ?string $creditedInvoiceNumber = null,
    ) {
        $this->id = Uuid::v7()->toRfc4122();
    }

    /**
     * @internal issued by the bundle when the order is paid
     */
    public static function forOrder(Order $order, ShopSettings $shop, string $number, \DateTimeImmutable $issuedAt): self
    {
        $lines = array_map(self::line(...), $order->getLines());

        return new self(
            InvoiceType::Invoice,
            $number,
            $order,
            self::INVOICE_KEY,
            $issuedAt,
            $order->getCurrency(),
            array_sum(array_column($lines, 'netCents')),
            array_sum(array_column($lines, 'taxCents')),
            $order->getTotal()->cents,
            self::seller($shop),
            self::customer($order->getCustomer()),
            $lines,
            self::breakdown($lines),
        );
    }

    /**
     * A credit note for the whole invoice: the same lines with negative amounts.
     *
     * @internal issued by the bundle when the payment is refunded
     */
    public static function creditNoteFor(self $invoice, ShopSettings $shop, string $number, string $issueKey, \DateTimeImmutable $issuedAt): self
    {
        if ($invoice->type !== InvoiceType::Invoice) {
            throw new \LogicException('A credit note corrects an invoice, not another credit note.');
        }
        $lines = array_map(static fn (array $line): array => [
            ...$line,
            'unitPriceCents' => -$line['unitPriceCents'],
            'netCents' => -$line['netCents'],
            'taxCents' => -$line['taxCents'],
            'grossCents' => -$line['grossCents'],
        ], $invoice->lines);

        return new self(
            InvoiceType::CreditNote,
            $number,
            $invoice->order,
            $issueKey,
            $issuedAt,
            $invoice->currency,
            -$invoice->netCents,
            -$invoice->taxCents,
            -$invoice->totalCents,
            self::seller($shop),
            $invoice->customer,
            $lines,
            self::breakdown($lines),
            $invoice->number,
        );
    }

    /**
     * A credit note for part of the invoice: one line per refunded item, with the amount and VAT the refund sent
     * back (what the customer paid for it after the discount).
     *
     * @internal issued by the bundle when part of an order is refunded
     */
    public static function creditNoteForRefund(self $invoice, Refund $refund, ShopSettings $shop, string $number, string $issueKey, \DateTimeImmutable $issuedAt): self
    {
        if ($invoice->type !== InvoiceType::Invoice) {
            throw new \LogicException('A credit note corrects an invoice, not another credit note.');
        }
        $orderLines = [];
        foreach ($refund->getOrder()->getLines() as $orderLine) {
            if ($orderLine->getId() !== null) {
                $orderLines[$orderLine->getId()] = $orderLine;
            }
        }

        $lines = [];
        foreach ($refund->getLines() as $refunded) {
            $orderLine = $orderLines[$refunded['line']] ?? throw new \LogicException('A refund line belongs to an order line.');
            $line = self::line($orderLine);
            $quantity = $refunded['quantity'];
            $gross = $refunded['grossCents'];
            // A unit price that does not divide evenly would not add up to the line, so the line becomes one unit.
            $even = $gross % $quantity === 0;
            $lines[] = [
                ...$line,
                'label' => $even ? $line['label'] : $quantity . ' × ' . $line['label'],
                'quantity' => $even ? $quantity : 1,
                'unitPriceCents' => -($even ? intdiv($gross, $quantity) : $gross),
                'unitPriceIncludesTax' => true,
                'netCents' => -($gross - $refunded['taxCents']),
                'taxCents' => -$refunded['taxCents'],
                'grossCents' => -$gross,
            ];
        }

        return new self(
            InvoiceType::CreditNote,
            $number,
            $invoice->order,
            $issueKey,
            $issuedAt,
            $invoice->currency,
            array_sum(array_column($lines, 'netCents')),
            array_sum(array_column($lines, 'taxCents')),
            -$refund->getAmountCents(),
            self::seller($shop),
            $invoice->customer,
            $lines,
            self::breakdown($lines),
            $invoice->number,
        );
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getType(): InvoiceType
    {
        return $this->type;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    /**
     * Null once the order (with its submission) is deleted; the invoice itself stays.
     */
    public function getOrder(): ?Order
    {
        return $this->order;
    }

    public function getIssueKey(): string
    {
        return $this->issueKey;
    }

    public function getIssuedAt(): \DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getNetCents(): int
    {
        return $this->netCents;
    }

    public function getTaxCents(): int
    {
        return $this->taxCents;
    }

    public function getTotalCents(): int
    {
        return $this->totalCents;
    }

    /**
     * @return Seller
     */
    public function getSeller(): array
    {
        return $this->seller;
    }

    /**
     * @return Customer
     */
    public function getCustomer(): array
    {
        return $this->customer;
    }

    /**
     * @return list<Line>
     */
    public function getLines(): array
    {
        return $this->lines;
    }

    /**
     * VAT per rate, scheme and country, summed from the lines.
     *
     * @return list<TaxRow>
     */
    public function getTaxBreakdown(): array
    {
        return $this->vatBreakdown;
    }

    /**
     * Whether the invoice must say that the customer accounts for the VAT.
     */
    public function isReverseCharged(): bool
    {
        return array_any($this->vatBreakdown, fn (array $row): bool => $row['scheme'] === TaxScheme::ReverseCharge->value);
    }

    public function getCreditedInvoiceNumber(): ?string
    {
        return $this->creditedInvoiceNumber;
    }

    /**
     * @return Line
     */
    private static function line(OrderLine $line): array
    {
        $tax = $line->getTaxDecision();

        return [
            'kind' => $line->getKind()->value,
            'label' => trim(($line->getItemTitle() !== null ? $line->getItemTitle() . ' – ' : '') . $line->getLabel() . ($line->getDescription() !== null ? ': ' . $line->getDescription() : '')),
            'quantity' => $line->getQuantity(),
            'unitPriceCents' => $line->getUnitPriceCents(),
            'unitPriceIncludesTax' => $line->isUnitPriceIncludingTax(),
            'netCents' => $line->getNetCents(),
            'taxCents' => $line->getTaxCents(),
            'grossCents' => $line->getGrossCents(),
            'tax' => $tax === null ? null : [
                'category' => $tax->category->value,
                'ratePpm' => $tax->ratePpm,
                'jurisdiction' => $tax->jurisdiction->code(),
                'scheme' => $tax->scheme->value,
                'supplyKind' => $tax->supplyKind?->value,
            ],
        ];
    }

    /**
     * @param list<Line> $lines
     *
     * @return list<TaxRow>
     */
    private static function breakdown(array $lines): array
    {
        $rows = [];
        foreach ($lines as $line) {
            $tax = $line['tax'];
            if ($tax === null) {
                continue;
            }
            $key = implode('|', [$tax['ratePpm'], $tax['scheme'], $tax['jurisdiction']]);
            $rows[$key] ??= [
                'ratePpm' => $tax['ratePpm'],
                'scheme' => $tax['scheme'],
                'jurisdiction' => $tax['jurisdiction'],
                'netCents' => 0,
                'taxCents' => 0,
                'grossCents' => 0,
            ];
            $rows[$key]['netCents'] += $line['netCents'];
            $rows[$key]['taxCents'] += $line['taxCents'];
            $rows[$key]['grossCents'] += $line['grossCents'];
        }

        return array_values($rows);
    }

    /**
     * @return Seller
     */
    private static function seller(ShopSettings $shop): array
    {
        return [
            'companyName' => $shop->getCompanyName(),
            'address' => $shop->getAddress(),
            'postalCode' => $shop->getPostalCode(),
            'city' => $shop->getCity(),
            'country' => $shop->getCountry(),
            'vatNumber' => $shop->chargesVat() ? $shop->getVatNumber() : null,
            'chamberOfCommerceNumber' => $shop->getChamberOfCommerceNumber(),
            'iban' => $shop->getIban()?->formatted(),
            'email' => $shop->getInvoiceEmail(),
            'chargesVat' => $shop->chargesVat(),
        ];
    }

    /**
     * @return Customer
     */
    private static function customer(CustomerTaxProfile $customer): array
    {
        return [
            'country' => $customer->country,
            'business' => $customer->business,
            'companyName' => $customer->companyName,
            'vatNumber' => $customer->vatNumber,
        ];
    }
}
