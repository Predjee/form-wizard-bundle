<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Invoice;

use Symfony\Component\Intl\Countries;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\InvoiceType;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxScheme;
use Yiggle\FormWizardBundle\Shared\Application\Money\MoneyFormatter;

/**
 * What an invoice template shows, with every amount and label already formatted for the locale, so templates and
 * renderers do no arithmetic.
 *
 * @internal
 */
final readonly class InvoiceDocument
{
    private const string DOMAIN = 'yiggle_form_wizard';

    public function __construct(
        private MoneyFormatter $money,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function of(Invoice $invoice, string $locale): array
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
                'vat' => $line['tax'] === null ? '' : $this->percentage($line['tax']['rateBasisPoints']) . '%',
                'amount' => $format($line['grossCents']),
            ], $invoice->getLines()),
            'subtotal' => $format($invoice->getNetCents()),
            'vat' => array_map(fn (array $row): array => [
                'label' => $this->vatLabel($row, $locale),
                'base' => $format($row['netCents']),
                'amount' => $format($row['taxCents']),
            ], $invoice->getVatBreakdown()),
            'total' => $format($invoice->getTotalCents()),
            'reverseCharged' => $invoice->isReverseCharged(),
            'chargesVat' => $seller['chargesVat'],
        ];
    }

    public function filename(Invoice $invoice, string $extension): string
    {
        $prefix = $invoice->getType() === InvoiceType::CreditNote ? 'credit-note' : 'invoice';

        return $prefix . '-' . preg_replace('/[^A-Za-z0-9._-]/', '-', $invoice->getNumber()) . '.' . $extension;
    }

    /**
     * @param array{rateBasisPoints: int, scheme: string, country: string, netCents: int, taxCents: int, grossCents: int} $row
     */
    private function vatLabel(array $row, string $locale): string
    {
        return match (TaxScheme::tryFrom($row['scheme'])) {
            TaxScheme::ReverseCharge => $this->translator->trans('yiggle_form_wizard.form.order_summary.vat_reverse_charge', [], self::DOMAIN, $locale),
            TaxScheme::Exempt => $this->translator->trans('yiggle_form_wizard.form.receipt.vat_exempt', [], self::DOMAIN, $locale),
            TaxScheme::OtherEuCountry => $this->translator->trans('yiggle_form_wizard.form.order_summary.vat_rate_country', [
                '%rate%' => $this->percentage($row['rateBasisPoints']),
                '%country%' => $this->country($row['country'], $locale),
            ], self::DOMAIN, $locale),
            default => $this->translator->trans('yiggle_form_wizard.form.receipt.vat_rate', [
                '%rate%' => $this->percentage($row['rateBasisPoints']),
            ], self::DOMAIN, $locale),
        };
    }

    private function percentage(int $basisPoints): string
    {
        return rtrim(rtrim(number_format($basisPoints / 100, 2, '.', ''), '0'), '.');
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
        return $this->translator->trans('yiggle_form_wizard.commerce.invoice.' . $key, $parameters, self::DOMAIN, $locale);
    }
}
