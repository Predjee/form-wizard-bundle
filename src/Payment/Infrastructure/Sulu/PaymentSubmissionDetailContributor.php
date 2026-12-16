<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Infrastructure\Sulu;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Ordering\Application\OfflinePayment\OfflinePayments;
use Yiggle\Hive\Ordering\Application\Refund\OrderRefunds;
use Yiggle\Hive\Ordering\Application\Refund\RefundableLines;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Mail\StatusMailType;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\Hive\Shared\Application\Money\MoneyFormatter;
use Yiggle\Hive\Submission\Application\Admin\NoticeTone;
use Yiggle\Hive\Submission\Application\Admin\SubmissionDetailContributorInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionDetailSection;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * The payment in the inbox pane: notices for an unfinished or failed payment, an unchecked VAT number and money on its
 * way back, the money section, the order's invoices and credit notes, and every payment's start, payment and refund
 * in the history.
 *
 * @internal
 */
final readonly class PaymentSubmissionDetailContributor implements SubmissionDetailContributorInterface
{
    public const string REFUND_ROUTE = 'hive_refund';

    public const string REFUND_DIALOG = 'refund';

    public const string OFFLINE_PAYMENT_ROUTE = 'hive_offline_payment';

    public const string OFFLINE_PAYMENT_UNDO_ROUTE = 'hive_offline_payment_undo';

    public const string OFFLINE_PAYMENT_DIALOG = 'offline_payment';

    private const string DOMAIN = 'admin';

    private PaymentMoneySection $moneySection;

    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
        private OrderRepositoryInterface $orders,
        private MoneyFormatter $money,
        private TranslatorInterface $translator,
        private ?InvoiceRepositoryInterface $invoices = null,
        private ?UrlGeneratorInterface $urls = null,
        ?OrderRefunds $orderRefunds = null,
        private ?RefundableLines $refundableLines = null,
        ?FormAccessInterface $formAccess = null,
        ?OfflinePayments $offlinePayments = null,
    ) {
        $this->moneySection = new PaymentMoneySection($money, $translator, $orderRefunds, $refundableLines, $formAccess, $offlinePayments);
    }

    #[\Override]
    public function sections(SubmissionInterface $submission, string $locale): array
    {
        $payment = $this->payments->latestOf($submission);
        $order = $this->orders->findBySubmission($submission);

        $sections = [];
        $notice = $payment === null ? null : $this->paymentNotice($submission, $payment, $locale);
        if ($notice !== null) {
            $sections[] = $notice;
        }
        if ($order?->getCustomer()->isTaxIdCheckPending() === true) {
            $sections[] = SubmissionDetailSection::notice(NoticeTone::Pending, $this->trans('vat_number_pending', [], $locale));
        }
        $refunds = $order === null ? null : $this->refundableLines?->amounts($order);
        if ($order !== null && $refunds !== null && $refunds['pending'] > 0) {
            $sections[] = SubmissionDetailSection::notice(NoticeTone::Pending, $this->trans('notice.refund_pending', [
                '%amount%' => $this->money->format($refunds['pending'], $order->getCurrency(), $locale),
            ], $locale));
        }
        if ($order !== null) {
            $sections[] = $this->moneySection->of($order, $payment, $refunds['refunded'] ?? 0, $locale);
            $documents = $this->invoices?->forOrder($order) ?? [];
            if ($documents !== []) {
                $sections[] = SubmissionDetailSection::documents(array_map(fn (InvoiceInterface $invoice): array => [
                    'label' => $this->trans('document.' . $invoice->getType()->value, [
                        '%number%' => $invoice->getNumber(),
                        '%date%' => \IntlDateFormatter::formatObject($invoice->getIssuedAt(), [\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE], $locale),
                        '%amount%' => $this->money->format($invoice->getTotalMinor(), $invoice->getCurrency(), $locale),
                    ], $locale),
                    'href' => $this->urls?->generate('hive_invoice_download', [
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
        return [self::REFUND_ROUTE, self::OFFLINE_PAYMENT_ROUTE, self::OFFLINE_PAYMENT_UNDO_ROUTE];
    }

    #[\Override]
    public function timeline(SubmissionInterface $submission): array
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

    private function paymentNotice(SubmissionInterface $submission, SubmissionPaymentInterface $payment, string $locale): ?SubmissionDetailSection
    {
        return match ($payment->getStatus()) {
            PaymentStatus::Open, PaymentStatus::Pending => $this->awaitingPaymentNotice($submission, $locale),
            PaymentStatus::Failed => SubmissionDetailSection::notice(NoticeTone::Problem, $this->trans('notice.payment_failed', [], $locale)),
            PaymentStatus::Cancelled, PaymentStatus::Expired => SubmissionDetailSection::notice(NoticeTone::Problem, $this->trans('notice.payment_stopped', [], $locale)),
            PaymentStatus::ChargedBack => SubmissionDetailSection::notice(NoticeTone::Problem, $this->trans('notice.payment_charged_back', [], $locale)),
            PaymentStatus::Completed, PaymentStatus::Refunded => null,
        };
    }

    private function awaitingPaymentNotice(SubmissionInterface $submission, string $locale): ?SubmissionDetailSection
    {
        $reminder = $submission->getForm()->getMailSettings()->getStatusMail(StatusMailType::PaymentReminder);
        if (! $reminder->enabled) {
            return null;
        }

        return SubmissionDetailSection::notice(NoticeTone::Pending, $this->trans('notice.awaiting_payment', [
            '%hours%' => $reminder->afterHours,
        ], $locale));
    }

    /**
     * @param array<string, int|string> $parameters
     */
    private function trans(string $key, array $parameters, string $locale): string
    {
        return $this->translator->trans('yiggle_hive.submission.inbox.detail.' . $key, $parameters, self::DOMAIN, $locale);
    }
}
