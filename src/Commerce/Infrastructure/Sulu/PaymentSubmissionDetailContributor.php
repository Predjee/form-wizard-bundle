<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu;

use Symfony\Component\Intl\Countries;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Order\OrderReceipt;
use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxDecision;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxScheme;
use Yiggle\FormWizardBundle\Shared\Application\Money\MoneyFormatter;
use Yiggle\FormWizardBundle\Submission\Application\Admin\NoticeTone;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailContributorInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailSection;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * The payment in the inbox pane: a money section built from the stored order lines, so a later price change never
 * alters it, the order's invoices and credit notes, notices for an unfinished or failed payment and an unchecked VAT
 * number, and every payment's start, payment and refund in the history.
 *
 * @internal
 */
final readonly class PaymentSubmissionDetailContributor implements SubmissionDetailContributorInterface
{
    private const string DOMAIN = 'admin';

    private const string WEBSITE_DOMAIN = 'yiggle_form_wizard';

    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
        private OrderRepositoryInterface $orders,
        private MoneyFormatter $money,
        private TranslatorInterface $translator,
        private ?InvoiceRepositoryInterface $invoices = null,
        private ?UrlGeneratorInterface $urls = null,
    ) {
    }

    #[\Override]
    public function sections(WizardSubmissionInterface $submission, string $locale): array
    {
        $payment = $this->payments->latestOf($submission);
        $order = $this->orders->findBySubmission($submission);

        $sections = [];
        $notice = $payment === null ? null : $this->paymentNotice($submission, $payment, $locale);
        if ($notice !== null) {
            $sections[] = $notice;
        }
        if ($order?->getCustomer()->isVatNumberPending() === true) {
            $sections[] = SubmissionDetailSection::notice(NoticeTone::Pending, $this->trans('vat_number_pending', [], $locale));
        }
        if ($order !== null) {
            $sections[] = $this->moneySection($order, $payment, $locale);
            $documents = $this->invoices?->forOrder($order) ?? [];
            if ($documents !== []) {
                $sections[] = SubmissionDetailSection::documents(array_map(fn (Invoice $invoice): array => [
                    'label' => $this->trans('document.' . $invoice->getType()->value, [
                        '%number%' => $invoice->getNumber(),
                        '%date%' => \IntlDateFormatter::formatObject($invoice->getIssuedAt(), [\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE], $locale),
                        '%amount%' => $this->money->format($invoice->getTotalCents(), $invoice->getCurrency(), $locale),
                    ], $locale),
                    'href' => $this->urls?->generate('fw_invoice_download', [
                        'id' => $invoice->getId(),
                    ]) ?? '',
                ], $documents));
            }
        }

        return $sections;
    }

    #[\Override]
    public function actionRoutes(): array
    {
        return [];
    }

    #[\Override]
    public function timeline(WizardSubmissionInterface $submission): array
    {
        $events = [];
        foreach ($this->payments->paymentsOf($submission) as $payment) {
            foreach ([
                'payment_started' => $payment->getStartedAt(),
                'paid' => $payment->getPaidAt(),
                'refunded' => $payment->getRefundedAt(),
            ] as $label => $at) {
                if ($at !== null) {
                    $events[] = [$label, $at];
                }
            }
        }

        return $events;
    }

    private function paymentNotice(WizardSubmissionInterface $submission, SubmissionPayment $payment, string $locale): ?SubmissionDetailSection
    {
        return match ($payment->getStatus()) {
            PaymentStatus::Open, PaymentStatus::Pending => $this->awaitingPaymentNotice($submission, $locale),
            PaymentStatus::Failed => SubmissionDetailSection::notice(NoticeTone::Problem, $this->trans('notice.payment_failed', [], $locale)),
            PaymentStatus::Cancelled, PaymentStatus::Expired => SubmissionDetailSection::notice(NoticeTone::Problem, $this->trans('notice.payment_stopped', [], $locale)),
            PaymentStatus::Completed, PaymentStatus::Refunded => null,
        };
    }

    private function awaitingPaymentNotice(WizardSubmissionInterface $submission, string $locale): ?SubmissionDetailSection
    {
        $reminder = $submission->getForm()->getMailSettings()->getStatusMail(StatusMailType::PaymentReminder);
        if (! $reminder->enabled) {
            return null;
        }

        return SubmissionDetailSection::notice(NoticeTone::Pending, $this->trans('notice.awaiting_payment', [
            '%hours%' => $reminder->afterHours,
        ], $locale));
    }

    private function moneySection(Order $order, ?SubmissionPayment $payment, string $locale): SubmissionDetailSection
    {
        $receipt = OrderReceipt::of($order);
        $currency = $order->getCurrency();
        $format = fn (int $cents): string => $this->money->format($cents, $currency, $locale);

        $lines = [];
        $discounts = [];
        foreach ($receipt->getLines() as $line) {
            if ($line->isDiscount()) {
                $discounts[] = [
                    'label' => $this->lineLabel($line),
                    'amount' => $format($line->amountCents),
                ];
                continue;
            }
            $lines[] = [
                'label' => $this->lineLabel($line),
                'quantity' => $line->quantity,
                'unitPrice' => $line->quantity > 1 ? $format($line->unitPriceCents()) : null,
                'amount' => $format($line->amountCents),
            ];
        }

        $vat = [];
        $reverseCharged = false;
        foreach ($receipt->getVatBreakdown() as $row) {
            $reverseCharged = $reverseCharged || $row['rate']->scheme === TaxScheme::ReverseCharge;
            $vat[] = [
                'label' => $this->vatLabel($row['rate'], $locale),
                'amount' => $format($row['vat']),
            ];
        }

        return SubmissionDetailSection::money([
            'status' => $payment?->getStatus()->value,
            'lines' => $lines,
            'discounts' => $discounts,
            'subtotal' => $vat === [] ? null : $format($receipt->getSubtotalCents()),
            'vat' => $vat,
            'total' => $format($receipt->getTotalCents()),
            'note' => $reverseCharged ? $this->translator->trans('yiggle_form_wizard.form.order_summary.reverse_charge_note', [], self::WEBSITE_DOMAIN, $locale) : null,
            'method' => $payment === null ? null : $this->trans('paid_via', [
                '%provider%' => $this->providerName($payment->getProvider(), $locale),
            ], $locale),
        ]);
    }

    private function lineLabel(ReceiptLine $line): string
    {
        return trim(($line->itemTitle !== null ? $line->itemTitle . ' – ' : '') . $line->label . ($line->description !== null ? ': ' . $line->description : ''));
    }

    private function vatLabel(TaxDecision $rate, string $locale): string
    {
        [$key, $parameters] = match (true) {
            $rate->scheme === TaxScheme::ReverseCharge => ['form.order_summary.vat_reverse_charge', []],
            $rate->isExempt() => ['form.receipt.vat_exempt', []],
            $rate->scheme === TaxScheme::OtherEuCountry => ['form.order_summary.vat_rate_country', [
                '%rate%' => $rate->getPercentage(),
                '%country%' => Countries::exists($rate->country) ? Countries::getName($rate->country, $locale) : $rate->country,
            ]],
            default => ['form.receipt.vat_rate', [
                '%rate%' => $rate->getPercentage(),
            ]],
        };

        return $this->translator->trans('yiggle_form_wizard.' . $key, $parameters, self::WEBSITE_DOMAIN, $locale);
    }

    private function providerName(string $alias, string $locale): string
    {
        $key = 'yiggle_form_wizard.commerce.payment_provider.' . $alias;
        $name = $this->translator->trans($key, [], self::DOMAIN, $locale);

        return $name === $key ? ucfirst($alias) : $name;
    }

    /**
     * @param array<string, int|string> $parameters
     */
    private function trans(string $key, array $parameters, string $locale): string
    {
        return $this->translator->trans('yiggle_form_wizard.submission.inbox.detail.' . $key, $parameters, self::DOMAIN, $locale);
    }
}
