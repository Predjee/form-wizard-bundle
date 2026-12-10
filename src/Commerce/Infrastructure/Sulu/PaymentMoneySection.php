<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Sulu;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\Intl\Countries;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\Hive\Commerce\Application\Order\OrderReceipt;
use Yiggle\Hive\Commerce\Application\Refund\OrderRefunds;
use Yiggle\Hive\Commerce\Application\Refund\RefundableLines;
use Yiggle\Hive\Commerce\Domain\Model\Order;
use Yiggle\Hive\Commerce\Domain\Model\OrderLine;
use Yiggle\Hive\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\Hive\Shared\Application\Money\MoneyFormatter;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Submission\Application\Admin\SectionAction;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Application\Admin\SubmissionDetailSection;

/**
 * The money section of a submission in the inbox pane, built from the stored order lines so a later price change
 * never alters it: lines with what is refunded of each, discounts, VAT per rate, the total, how it was paid, and the
 * *Refund money…* action for an editor who may refund an order its provider can refund.
 *
 * @phpstan-import-type RefundRow from RefundableLines
 *
 * @internal
 */
final readonly class PaymentMoneySection
{
    private const string DOMAIN = 'admin';

    private const string WEBSITE_DOMAIN = 'yiggle_hive';

    public function __construct(
        private MoneyFormatter $money,
        private TranslatorInterface $translator,
        private ?OrderRefunds $orderRefunds = null,
        private ?RefundableLines $refundableLines = null,
        private ?FormAccessInterface $formAccess = null,
    ) {
    }

    public function of(Order $order, ?SubmissionPayment $payment, int $refundedCents, string $locale): SubmissionDetailSection
    {
        $receipt = OrderReceipt::of($order);
        $currency = $order->getCurrency();
        $format = fn (int $cents): string => $this->money->format($cents, $currency, $locale);
        $rows = [];
        foreach ($this->refundableLines?->rows($order) ?? [] as $row) {
            $rows[$row['position']] = $row;
        }
        // OrderReceipt builds one receipt line per position, in position order.
        $positions = array_values(array_unique(array_map(static fn (OrderLine $line): int => $line->getPosition(), $order->getLines())));
        sort($positions);

        [$lines, $discounts] = $this->lines($receipt, $rows, $positions, $format, $locale);
        $vat = [];
        foreach ($receipt->getVatBreakdown() as $row) {
            $vat[] = [
                'label' => $this->vatLabel($row['rate'], $locale),
                'amount' => $format($row['vat']),
            ];
        }
        $reverseCharged = array_any($receipt->getVatBreakdown(), static fn (array $row): bool => $row['rate']->scheme === TaxScheme::ReverseCharge);

        $section = SubmissionDetailSection::money([
            'status' => $payment?->getStatus()->value,
            'lines' => $lines,
            'discounts' => $discounts,
            'subtotal' => $vat === [] ? null : $format($receipt->getSubtotalCents()),
            'vat' => $vat,
            'total' => $format($receipt->getTotalCents()),
            'note' => $reverseCharged ? $this->translator->trans('yiggle_hive.form.order_summary.reverse_charge_note', [], self::WEBSITE_DOMAIN, $locale) : null,
            'method' => $payment === null ? null : $this->trans('paid_via', [
                '%provider%' => $this->providerName($payment->getProvider(), $locale),
            ], $locale),
            'refunded' => $refundedCents > 0 ? $format($refundedCents) : null,
            'refundHint' => $this->hasMoneyLeft($order, $rows) && ! $this->canRefund($order) ? $this->trans('refund_elsewhere', [], $locale) : null,
        ]);

        return $this->mayRefund($order) ? $section->withActions(new SectionAction(
            'refund',
            $this->trans('refund_action', [], $locale),
            PaymentSubmissionDetailContributor::REFUND_ROUTE,
            [
                'uuid' => $order->getSubmission()->getUuid(),
            ],
            dialog: PaymentSubmissionDetailContributor::REFUND_DIALOG,
        )) : $section;
    }

    /**
     * The bought lines with what is refunded of each, and the discounts apart.
     *
     * @param array<int, RefundRow> $rows refund rows by order line position
     * @param list<int> $positions the order line position of each receipt line
     * @param \Closure(int): string $format
     *
     * @return array{list<array{label: string, quantity: int, unitPrice: string|null, amount: string, refunded: string|null}>, list<array{label: string, amount: string}>}
     */
    private function lines(WizardReceiptInterface $receipt, array $rows, array $positions, \Closure $format, string $locale): array
    {
        $lines = [];
        $discounts = [];
        foreach ($receipt->getLines() as $index => $line) {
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
                'refunded' => $this->refundedText($rows[$positions[$index] ?? -1] ?? null, $locale),
            ];
        }

        return [$lines, $discounts];
    }

    /**
     * @param RefundRow|null $row
     */
    private function refundedText(?array $row, string $locale): ?string
    {
        if ($row === null || $row['refunded'] === 0) {
            return null;
        }

        return $row['refunded'] === $row['quantity'] && $row['quantity'] === 1
            ? $this->trans('line_refunded', [], $locale)
            : $this->trans('line_refunded_count', [
                '%refunded%' => $row['refunded'],
                '%quantity%' => $row['quantity'],
            ], $locale);
    }

    /**
     * @param array<int, RefundRow> $rows
     */
    private function hasMoneyLeft(Order $order, array $rows): bool
    {
        return $order->getState()->hasRefundableMoney() && array_any($rows, static fn (array $row): bool => $row['left'] > 0);
    }

    private function canRefund(Order $order): bool
    {
        return $this->orderRefunds?->canRefund($order) ?? false;
    }

    /**
     * The same checks as the refund endpoints, so the action is only offered to an editor it would work for.
     */
    private function mayRefund(Order $order): bool
    {
        $formUuid = $order->getSubmission()->getForm()->getUuid();

        return $this->formAccess !== null
            && $this->canRefund($order)
            && $this->formAccess->isGranted($formUuid, SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            && $this->formAccess->isGranted($formUuid, CommerceAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            && $this->formAccess->isGranted($formUuid, CommerceAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT);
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
            $rate->scheme->namesJurisdiction() => ['form.order_summary.vat_rate_country', [
                '%rate%' => $rate->getPercentage(),
                '%country%' => Countries::exists($rate->jurisdiction->country) ? Countries::getName($rate->jurisdiction->country, $locale) : $rate->jurisdiction->code(),
            ]],
            default => ['form.receipt.vat_rate', [
                '%rate%' => $rate->getPercentage(),
            ]],
        };

        return $this->translator->trans('yiggle_hive.' . $key, $parameters, self::WEBSITE_DOMAIN, $locale);
    }

    private function providerName(string $alias, string $locale): string
    {
        $key = 'yiggle_hive.commerce.payment_provider.' . $alias;
        $name = $this->translator->trans($key, [], self::DOMAIN, $locale);

        return $name === $key ? ucfirst($alias) : $name;
    }

    /**
     * @param array<string, int|string> $parameters
     */
    private function trans(string $key, array $parameters, string $locale): string
    {
        return $this->translator->trans('yiggle_hive.submission.inbox.detail.' . $key, $parameters, self::DOMAIN, $locale);
    }
}
