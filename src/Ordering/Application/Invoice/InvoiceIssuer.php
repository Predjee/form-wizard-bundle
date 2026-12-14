<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Invoice;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Application\Admin\Shop\ShopSettingsSummaries;
use Yiggle\Hive\Ordering\Domain\Event\CreditNoteIssuedEvent;
use Yiggle\Hive\Ordering\Domain\Event\InvoiceIssuedEvent;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Model\OrderState;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Ordering\Domain\Model\RefundInterface;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Ordering\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;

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
     * Whether paying an order of the form issues an invoice: the form sends one and the business details are complete.
     */
    public function invoicesOnPayment(FormInterface $form): bool
    {
        return $this->paymentSettings->settingsFor($form)->getInvoiceMode() === InvoiceMode::OnPayment
            && $this->completeShop() !== null;
    }

    /**
     * @return InvoiceInterface|null null when the order is not paid, its form sends no invoice or the business details are
     *                      incomplete
     */
    public function invoice(OrderInterface $order): ?InvoiceInterface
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

        $invoice = $this->numbered($shop, static fn (string $number, \DateTimeImmutable $at): InvoiceInterface => Invoice::forOrder(Order::of($order), $shop, $number, $at));
        $this->events->dispatch(new InvoiceIssuedEvent($invoice));

        return $invoice;
    }

    /**
     * Credits the whole invoice, or only the refund's lines when the refund sent back part of the order.
     *
     * @return InvoiceInterface|null null when the order has no invoice to credit or the business details are incomplete
     */
    public function creditNote(OrderInterface $order, string $refundKey, ?RefundInterface $refund = null): ?InvoiceInterface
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

        $whole = $refund === null || $refund->getAmountMinor() === $order->getTotal()->minor;
        $creditNote = $this->numbered($shop, static fn (string $number, \DateTimeImmutable $at): InvoiceInterface => $whole
            ? Invoice::creditNoteFor(Invoice::of($invoice), $shop, $number, $refundKey, $at)
            : Invoice::creditNoteForRefund(Invoice::of($invoice), Refund::of($refund), $shop, $number, $refundKey, $at));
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
     * @param \Closure(string, \DateTimeImmutable): InvoiceInterface $create
     */
    private function numbered(ShopSettings $shop, \Closure $create): InvoiceInterface
    {
        $at = $this->clock->now();
        $format = $shop->getInvoiceNumberFormat();
        $year = $format->withYear ? (int) $at->format('Y') : 0;

        return $this->invoices->issueNumbered(Invoice::SERIES, $year, static fn (int $sequence): InvoiceInterface => $create($format->format($sequence, $at), $at));
    }
}
