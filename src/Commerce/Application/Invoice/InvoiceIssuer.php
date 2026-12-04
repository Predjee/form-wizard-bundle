<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Invoice;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop\ShopSettingsSummaries;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\CreditNoteIssuedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\InvoiceIssuedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\InvoiceMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderState;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;

/**
 * Issues the invoice of a paid order and the credit note of a refund, each once: asking again returns the document
 * already issued, so a repeated webhook issues nothing new.
 *
 * @internal
 */
final readonly class InvoiceIssuer
{
    public function __construct(
        private InvoiceRepositoryInterface $invoices,
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
        private ShopSettingsRepositoryInterface $shopSettings,
        private EventDispatcherInterface $events,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /**
     * @return Invoice|null null when the order is not paid, its form sends no invoice or the business details are
     *                      incomplete
     */
    public function invoice(Order $order): ?Invoice
    {
        if ($order->getState() !== OrderState::Paid) {
            return null;
        }
        if ($this->paymentSettings->settingsFor($order->getSubmission()->getForm())->getInvoiceMode() !== InvoiceMode::OnPayment) {
            return null;
        }
        $shop = $this->completeShop();
        if ($shop === null) {
            return null;
        }
        $existing = $this->invoices->findByIssueKey($order, Invoice::INVOICE_KEY);
        if ($existing !== null) {
            return $existing;
        }

        $invoice = $this->numbered($shop, static fn (string $number, \DateTimeImmutable $at): Invoice => Invoice::forOrder($order, $shop, $number, $at));
        $this->events->dispatch(new InvoiceIssuedEvent($invoice));

        return $invoice;
    }

    /**
     * @return Invoice|null null when the order has no invoice to credit or the business details are incomplete
     */
    public function creditNote(Order $order, string $refundKey): ?Invoice
    {
        if ($refundKey === Invoice::INVOICE_KEY) {
            throw new \InvalidArgumentException('A refund key cannot be the invoice key.');
        }
        $invoice = $this->invoices->findByIssueKey($order, Invoice::INVOICE_KEY);
        if ($invoice === null) {
            return null;
        }
        $existing = $this->invoices->findByIssueKey($order, $refundKey);
        if ($existing !== null) {
            return $existing;
        }
        $shop = $this->completeShop();
        if ($shop === null) {
            return null;
        }

        $creditNote = $this->numbered($shop, static fn (string $number, \DateTimeImmutable $at): Invoice => Invoice::creditNoteFor($invoice, $shop, $number, $refundKey, $at));
        $this->events->dispatch(new CreditNoteIssuedEvent($creditNote));

        return $creditNote;
    }

    private function completeShop(): ?ShopSettings
    {
        $shop = $this->shopSettings->find();

        return $shop !== null && ShopSettingsSummaries::missingDetails($shop) === [] ? $shop : null;
    }

    /**
     * Invoices and credit notes share one series, so no two documents ever carry the same number.
     *
     * @param \Closure(string, \DateTimeImmutable): Invoice $create
     */
    private function numbered(ShopSettings $shop, \Closure $create): Invoice
    {
        $at = $this->clock->now();
        $format = $shop->getInvoiceNumberFormat();
        $year = $format->withYear ? (int) $at->format('Y') : 0;

        return $this->invoices->issueNumbered(Invoice::SERIES, $year, static fn (int $sequence): Invoice => $create($format->format($sequence, $at), $at));
    }
}
