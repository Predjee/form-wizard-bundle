<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

/**
 * Whether and how a form takes payment: mode, provider, currency, fixed amount, discount codes, receipt, who buys
 * from where, and whether an invoice is sent.
 *
 * @api
 * @experimental
 */
#[ORM\Embeddable]
final class PaymentSettings
{
    private const string CURRENCY_PATTERN = '/^[A-Z]{3}$/D';

    #[ORM\Column(name: 'currency', type: 'string', length: 3, options: [
        'default' => 'EUR',
    ])]
    private string $currency;

    #[ORM\Column(name: 'fixed_amount', type: 'decimal', precision: 10, scale: 2, nullable: true)]
    private ?string $fixedAmount;

    public function __construct(
        #[ORM\Column(name: 'payment_mode', length: 50, enumType: PaymentMode::class)]
        private PaymentMode $paymentMode = PaymentMode::Offline,
        #[ORM\Column(name: 'payment_provider', type: 'string', length: 255, nullable: true)]
        private ?string $paymentProvider = null,
        string $currency = 'EUR',
        ?string $fixedAmount = null,
        #[ORM\Column(name: 'discount_codes_enabled', type: 'boolean', options: [
            'default' => false,
        ])]
        private bool $discountCodesEnabled = false,
        #[ORM\Column(name: 'show_receipt', type: 'boolean')]
        private bool $showReceipt = false,
        #[ORM\Column(name: 'buyers', length: 30, enumType: Buyers::class, options: [
            'default' => 'consumers',
        ])]
        private Buyers $buyers = Buyers::Consumers,
        #[ORM\Column(name: 'sales_region', length: 20, enumType: SalesRegion::class, options: [
            'default' => 'home_country',
        ])]
        private SalesRegion $salesRegion = SalesRegion::HomeCountry,
        #[ORM\Column(name: 'invoice_mode', length: 20, enumType: InvoiceMode::class, options: [
            'default' => 'off',
        ])]
        private InvoiceMode $invoiceMode = InvoiceMode::Off,
        #[ORM\Column(name: 'supply_kind', length: 20, enumType: SupplyKind::class, options: [
            'default' => 'admission',
        ])]
        private SupplyKind $supplyKind = SupplyKind::Admission,
    ) {
        $this->currency = self::currency($currency);
        $this->fixedAmount = self::amount($fixedAmount);
    }

    public function getPaymentMode(): PaymentMode
    {
        return $this->paymentMode;
    }

    public function getPaymentProvider(): ?string
    {
        return $this->paymentProvider;
    }

    /**
     * ISO 4217 code, for example "EUR".
     */
    public function getCurrency(): string
    {
        return $this->currency;
    }

    /**
     * Normalised decimal string with two decimals ("10.50"), or null when the form has no fixed amount.
     */
    public function getFixedAmount(): ?string
    {
        return $this->fixedAmount;
    }

    public function isDiscountCodesEnabled(): bool
    {
        return $this->discountCodesEnabled;
    }

    public function getShowReceipt(): bool
    {
        return $this->showReceipt;
    }

    /**
     * Whether the form sells anything but a ticket to consumers in the seller's own country, the case every simple
     * registration is.
     */
    public function hasOwnCustomers(): bool
    {
        return $this->supplyKind !== SupplyKind::Admission
            || $this->buyers !== Buyers::Consumers
            || $this->salesRegion !== SalesRegion::HomeCountry;
    }

    public function getBuyers(): Buyers
    {
        return $this->buyers;
    }

    public function getSalesRegion(): SalesRegion
    {
        return $this->salesRegion;
    }

    public function getInvoiceMode(): InvoiceMode
    {
        return $this->invoiceMode;
    }

    public function withPaymentMode(PaymentMode $paymentMode): self
    {
        $clone = clone $this;
        $clone->paymentMode = $paymentMode;

        return $clone;
    }

    public function withPaymentProvider(?string $paymentProvider): self
    {
        $clone = clone $this;
        $clone->paymentProvider = $paymentProvider;

        return $clone;
    }

    public function withCurrency(string $currency): self
    {
        $clone = clone $this;
        $clone->currency = self::currency($currency);

        return $clone;
    }

    /**
     * Accepts a comma or a dot as decimal separator; an empty string clears the amount.
     */
    public function withFixedAmount(?string $fixedAmount): self
    {
        $clone = clone $this;
        $clone->fixedAmount = self::amount($fixedAmount);

        return $clone;
    }

    public function withDiscountCodesEnabled(bool $discountCodesEnabled): self
    {
        $clone = clone $this;
        $clone->discountCodesEnabled = $discountCodesEnabled;

        return $clone;
    }

    public function withShowReceipt(bool $showReceipt): self
    {
        $clone = clone $this;
        $clone->showReceipt = $showReceipt;

        return $clone;
    }

    public function withBuyers(Buyers $buyers): self
    {
        $clone = clone $this;
        $clone->buyers = $buyers;

        return $clone;
    }

    public function withSalesRegion(SalesRegion $salesRegion): self
    {
        $clone = clone $this;
        $clone->salesRegion = $salesRegion;

        return $clone;
    }

    /**
     * What visitors pay for, which decides whose VAT applies to a customer abroad.
     */
    public function getSupplyKind(): SupplyKind
    {
        return $this->supplyKind;
    }

    public function withSupplyKind(SupplyKind $supplyKind): self
    {
        $clone = clone $this;
        $clone->supplyKind = $supplyKind;

        return $clone;
    }

    public function withInvoiceMode(InvoiceMode $invoiceMode): self
    {
        $clone = clone $this;
        $clone->invoiceMode = $invoiceMode;

        return $clone;
    }

    private static function currency(string $currency): string
    {
        if (preg_match(self::CURRENCY_PATTERN, $currency) !== 1) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a three-letter ISO 4217 currency code.', $currency));
        }

        return $currency;
    }

    private static function amount(?string $amount): ?string
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        $normalised = str_replace(',', '.', trim($amount));
        if (! is_numeric($normalised)) {
            throw new \InvalidArgumentException('fixedAmount must be numeric');
        }

        return number_format((float) $normalised, 2, '.', '');
    }
}
