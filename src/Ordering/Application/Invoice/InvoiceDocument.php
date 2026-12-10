<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Invoice;

use Symfony\Component\Intl\Countries;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceType;
use Yiggle\Hive\Shared\Application\Money\MoneyFormatter;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;

/**
 * What an invoice template shows, with every amount and label already formatted for the locale, so templates and
 * renderers do no arithmetic.
 *
 * @internal
 *
 * @phpstan-import-type Line from InvoiceInterface
 * @phpstan-import-type TaxRow from InvoiceInterface
 */
final readonly class InvoiceDocument
{
    private const string DOMAIN = 'yiggle_hive';

    public function __construct(
        private MoneyFormatter $money,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function of(InvoiceInterface $invoice, string $locale): array
    {
        $format = fn (int $cents): string => $this->money->format($cents, $invoice->getCurrency(), $locale);
        $seller = $invoice->getSeller();
        $customer = $invoice->getCustomer();

        return [
            'title' => $this->trans($invoice->getType() === InvoiceType::CreditNote ? 'credit_note' : 'invoice', [], $locale),
            'number' => $invoice->getNumber(),
            'date' => \IntlDateFormatter::formatObject($invoice->getIssuedAt(), [\IntlDateFormatter::LONG, \IntlDateFormatter::NONE], $locale),
            'creditedNumber' => $invoice->getCreditedInvoiceNumber(),
            'seller' => [
                ...$seller,
                'countryName' => $this->country($seller['country'], $locale),
            ],
            'customer' => [
                ...$customer,
                'countryName' => $customer['country'] === null ? null : $this->country($customer['country'], $locale),
            ],
            'lines' => array_map(fn (array $line): array => [
                'label' => $line['label'],
                'quantity' => $line['quantity'],
                'unitPrice' => $format($line['unitPriceCents']),
                'vat' => $line['tax'] === null ? '' : TaxDecision::percentageOf($line['tax']['ratePpm']) . '%',
                'amount' => $format($line['grossCents']),
            ], $invoice->getLines()),
            'subtotal' => $format($invoice->getNetCents()),
            'vat' => array_map(fn (array $row): array => [
                'label' => $this->vatLabel($row, $locale),
                'base' => $format($row['netCents']),
                'amount' => $format($row['taxCents']),
            ], $invoice->getTaxBreakdown()),
            'total' => $format($invoice->getTotalCents()),
            'reverseCharged' => $invoice->isReverseCharged(),
            'chargesTax' => $seller['chargesTax'],
            'taxName' => $this->taxName($taxName = self::taxNameOf($invoice->getLines()), $locale),
            'taxNameInSentence' => $this->translator->trans('yiggle_hive.tax.in_sentence.' . $taxName, [], self::DOMAIN, $locale),
            'taxNumberLabel' => $this->translator->trans('yiggle_hive.tax.number.' . $taxName, [], self::DOMAIN, $locale),
        ];
    }

    public function filename(InvoiceInterface $invoice, string $extension): string
    {
        $prefix = $invoice->getType() === InvoiceType::CreditNote ? 'credit-note' : 'invoice';

        return $prefix . '-' . preg_replace('/[^A-Za-z0-9._-]/', '-', $invoice->getNumber()) . '.' . $extension;
    }

    /**
     * @param TaxRow $row
     */
    private function vatLabel(array $row, string $locale): string
    {
        $scheme = TaxScheme::tryFrom($row['scheme']);
        $name = $this->taxName($row['name'], $locale);

        return match (true) {
            $scheme === TaxScheme::ReverseCharge => $this->translator->trans('yiggle_hive.form.order_summary.vat_reverse_charge', [], self::DOMAIN, $locale),
            $scheme === TaxScheme::Exempt => $this->translator->trans('yiggle_hive.form.receipt.tax_exempt', [
                '%name%' => $name,
            ], self::DOMAIN, $locale),
            $scheme?->namesJurisdiction() === true => $this->translator->trans('yiggle_hive.form.order_summary.tax_rate_country', [
                '%name%' => $name,
                '%rate%' => TaxDecision::percentageOf($row['ratePpm']),
                '%country%' => $this->country(TaxJurisdiction::fromCode($row['jurisdiction'])->country, $locale),
            ], self::DOMAIN, $locale),
            default => $this->translator->trans('yiggle_hive.form.receipt.tax_rate', [
                '%name%' => $name,
                '%rate%' => TaxDecision::percentageOf($row['ratePpm']),
            ], self::DOMAIN, $locale),
        };
    }

    private function taxName(string $name, string $locale): string
    {
        return $this->translator->trans('yiggle_hive.tax.name.' . $name, [], self::DOMAIN, $locale);
    }

    /**
     * The regime's name of the tax on this invoice: one regime decides every line of a sale.
     *
     * @param list<Line> $lines
     */
    private static function taxNameOf(array $lines): string
    {
        foreach ($lines as $line) {
            if ($line['tax'] !== null) {
                return $line['tax']['name'];
            }
        }

        return TaxDecision::TAX;
    }

    private function country(string $code, string $locale): string
    {
        return Countries::exists($code) ? Countries::getName($code, $locale) : $code;
    }

    /**
     * @param array<string, string> $parameters
     */
    private function trans(string $key, array $parameters, string $locale): string
    {
        return $this->translator->trans('yiggle_hive.commerce.invoice.' . $key, $parameters, self::DOMAIN, $locale);
    }
}
