<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;

/**
 * An issued invoice or credit note. It stores a snapshot of the seller, the customer, the lines and the VAT per rate
 * and scheme, summed from the stored order lines, so it never changes after it is issued, not even when the order,
 * the shop settings or the order's submission change or go away.
 *
 * @phpstan-import-type Seller from InvoiceInterface
 * @phpstan-import-type Customer from InvoiceInterface
 * @phpstan-import-type Tax from InvoiceInterface
 * @phpstan-import-type Line from InvoiceInterface
 * @phpstan-import-type TaxRow from InvoiceInterface
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_invoices')]
#[ORM\UniqueConstraint(name: 'hive_invoices_number', columns: ['number'])]
#[ORM\UniqueConstraint(name: 'hive_invoices_order_issue', columns: ['order_id', 'issue_key'])]
final class Invoice implements InvoiceInterface
{
    public const string SERIES = 'default';

    /**
     * The issue key of an order's invoice; credit notes carry the key of the refund they document.
     */
    public const string INVOICE_KEY = 'invoice';

    /**
     * Every line counts in units ("one", UN/ECE Recommendation 20).
     */
    public const string UNIT_CODE = 'C62';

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
        private int $netMinor,
        #[ORM\Column(name: 'tax_cents', type: 'integer')]
        private int $taxMinor,
        #[ORM\Column(name: 'total_cents', type: 'integer')]
        private int $totalMinor,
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
     * The bundle's Invoice behind the interface it hands out; only the bundle implements the interface.
     */
    public static function of(InvoiceInterface $invoice): self
    {
        return $invoice instanceof self ? $invoice : throw new \LogicException(\sprintf('Expected a %s, got %s.', self::class, $invoice::class));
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
            array_sum(array_column($lines, 'netMinor')),
            array_sum(array_column($lines, 'taxMinor')),
            $order->getTotal()->minor,
            self::seller($shop),
            self::customer($order, $shop),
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
            'unitPriceMinor' => -$line['unitPriceMinor'],
            'netMinor' => -$line['netMinor'],
            'taxMinor' => -$line['taxMinor'],
            'grossMinor' => -$line['grossMinor'],
        ], $invoice->lines);

        return new self(
            InvoiceType::CreditNote,
            $number,
            $invoice->order,
            $issueKey,
            $issuedAt,
            $invoice->currency,
            -$invoice->netMinor,
            -$invoice->taxMinor,
            -$invoice->totalMinor,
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
            $gross = $refunded['grossMinor'];
            // A unit price that does not divide evenly would not add up to the line, so the line becomes one unit; so
            // does a refund of an amount, which sends no units back.
            $even = $quantity > 0 && $gross % $quantity === 0;
            $lines[] = [
                ...$line,
                'label' => $even || $quantity === 0 ? $line['label'] : $quantity . ' × ' . $line['label'],
                'quantity' => $even ? $quantity : 1,
                'unitPriceMinor' => -($even ? intdiv($gross, $quantity) : $gross),
                'unitPriceIncludesTax' => true,
                'netMinor' => -($gross - $refunded['taxMinor']),
                'taxMinor' => -$refunded['taxMinor'],
                'grossMinor' => -$gross,
            ];
        }

        return new self(
            InvoiceType::CreditNote,
            $number,
            $invoice->order,
            $issueKey,
            $issuedAt,
            $invoice->currency,
            array_sum(array_column($lines, 'netMinor')),
            array_sum(array_column($lines, 'taxMinor')),
            -$refund->getAmountMinor(),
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

    public function getNetMinor(): int
    {
        return $this->netMinor;
    }

    public function getTaxMinor(): int
    {
        return $this->taxMinor;
    }

    public function getTotalMinor(): int
    {
        return $this->totalMinor;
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
            'unitPriceMinor' => $line->getUnitPriceMinor(),
            'unitPriceIncludesTax' => $line->isUnitPriceIncludingTax(),
            'netMinor' => $line->getNetMinor(),
            'taxMinor' => $line->getTaxMinor(),
            'grossMinor' => $line->getGrossMinor(),
            'unitCode' => self::UNIT_CODE,
            'tax' => $tax === null ? null : self::tax($tax),
        ];
    }

    /**
     * @return Tax
     */
    private static function tax(TaxDecision $tax): array
    {
        $category = InvoiceTaxCategory::of($tax);

        return [
            'category' => $tax->category->value,
            'ratePpm' => $tax->ratePpm,
            'jurisdiction' => $tax->jurisdiction->code(),
            'scheme' => $tax->scheme->value,
            'supplyKind' => $tax->supplyKind?->value,
            'name' => $tax->taxName,
            'code' => $category->value,
            'exemptionReason' => $category->exemptionReasonCode(),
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
            $code = $tax['code'] ?? null;
            $key = implode('|', [$tax['ratePpm'], $tax['scheme'], $tax['jurisdiction'], $tax['name'], $code]);
            $rows[$key] ??= [
                'ratePpm' => $tax['ratePpm'],
                'scheme' => $tax['scheme'],
                'jurisdiction' => $tax['jurisdiction'],
                'name' => $tax['name'],
                'code' => $code,
                'exemptionReason' => $tax['exemptionReason'] ?? null,
                'netMinor' => 0,
                'taxMinor' => 0,
                'grossMinor' => 0,
            ];
            $rows[$key]['netMinor'] += $line['netMinor'];
            $rows[$key]['taxMinor'] += $line['taxMinor'];
            $rows[$key]['grossMinor'] += $line['grossMinor'];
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
            'taxNumber' => $shop->chargesTax() ? $shop->getTaxNumber() : null,
            'chamberOfCommerceNumber' => $shop->getChamberOfCommerceNumber(),
            'iban' => $shop->getIban()?->formatted(),
            'email' => $shop->getInvoiceEmail(),
            'chargesTax' => $shop->chargesTax(),
            'electronicAddress' => $shop->getElectronicAddress()?->toString(),
        ];
    }

    /**
     * @return Customer
     */
    private static function customer(Order $order, ShopSettings $shop): array
    {
        $customer = $order->getCustomer();
        $billing = $order->getBilling();

        return [
            'country' => $customer->country,
            'business' => $customer->business,
            'companyName' => $customer->companyName,
            'taxId' => $customer->taxId,
            'name' => $billing->name,
            'street' => $billing->street,
            'postalCode' => $billing->postalCode ?? $customer->postalCode,
            'city' => $billing->city,
            'countryCode' => $customer->country ?? $shop->getCountry(),
            'reference' => $billing->reference,
        ];
    }
}
