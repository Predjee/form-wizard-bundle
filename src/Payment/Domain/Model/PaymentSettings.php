<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

/**
 * Whether and how a form takes payment: mode, provider, currency, fixed amount, discount codes, receipt, whether an
 * invoice is sent, and who buys from where when that differs from the shop settings.
 *
 * @api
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
        #[ORM\Column(name: 'buyers', length: 30, nullable: true, enumType: Buyers::class)]
        private ?Buyers $buyers = null,
        #[ORM\Column(name: 'sales_region', length: 20, nullable: true, enumType: SalesRegion::class)]
        private ?SalesRegion $salesRegion = null,
        #[ORM\Column(name: 'invoice_mode', length: 20, enumType: InvoiceMode::class, options: [
            'default' => 'off',
        ])]
        private InvoiceMode $invoiceMode = InvoiceMode::Off,
    ) {
        $this->currency = self::currency($currency);
        $this->fixedAmount = self::amount($fixedAmount);
    }

    /**
     * The settings of a form that never chose how visitors pay: online through the provider when the installation has
     * exactly one, offline otherwise. With several, an online default would leave the form unsaveable until the editor
     * picks one, so they choose the mode too.
     *
     * @param list<string> $enabledProviders aliases of the payment providers enabled for the installation
     */
    public static function defaultFor(array $enabledProviders): self
    {
        if (\count($enabledProviders) !== 1) {
            return new self(PaymentMode::Offline);
        }

        return new self(PaymentMode::Online, $enabledProviders[0]);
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
     * Who buys through this form, or null while it follows the shop settings.
     */
    public function getBuyers(): ?Buyers
    {
        return $this->buyers;
    }

    /**
     * Where this form's customers live, or null while it follows the shop settings.
     */
    public function getSalesRegion(): ?SalesRegion
    {
        return $this->salesRegion;
    }

    /**
     * Whether the form has its own answers to who buys and where, instead of the shop's.
     */
    public function hasOwnCustomers(): bool
    {
        return $this->buyers !== null || $this->salesRegion !== null;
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

    /**
     * The form's own answers to who buys and where; both or neither, so a form never half follows the shop.
     */
    public function withOwnCustomers(Buyers $buyers, SalesRegion $salesRegion): self
    {
        $clone = clone $this;
        $clone->buyers = $buyers;
        $clone->salesRegion = $salesRegion;

        return $clone;
    }

    public function withShopCustomers(): self
    {
        $clone = clone $this;
        $clone->buyers = null;
        $clone->salesRegion = null;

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
