<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Tax;

use Symfony\Component\Intl\Countries;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Shared\Application\Money\MoneyFormatter;
use Yiggle\Hive\Shared\Domain\Tax\TaxBreakdownRow;
use Yiggle\Hive\Shared\Domain\Tax\TaxRowKind;

/**
 * Names the rows of a tax breakdown the same way on the order summary, in mails, in the admin and on invoices:
 * "VAT 21%", "VAT 19% (Germany)", "VAT reverse-charged", "VAT exempt", and a consumer's "Including €2.10 VAT (21%)".
 *
 * @internal
 */
final readonly class TaxRowLabels
{
    private const string DOMAIN = 'yiggle_hive';

    public function __construct(
        private TranslatorInterface $translator,
        private MoneyFormatter $money = new MoneyFormatter(),
    ) {
    }

    public function label(TaxBreakdownRow $row, ?string $locale = null): string
    {
        $name = $this->trans('yiggle_hive.tax.name.' . $row->taxName, [], $locale);

        return match ($row->kind) {
            TaxRowKind::ReverseCharge => $this->trans('yiggle_hive.form.order_summary.vat_reverse_charge', [], $locale),
            TaxRowKind::Exempt => $this->trans('yiggle_hive.form.receipt.tax_exempt', [
                '%name%' => $name,
            ], $locale),
            TaxRowKind::ForeignRate => $this->trans('yiggle_hive.form.order_summary.tax_rate_country', [
                '%name%' => $name,
                '%rate%' => $row->getPercentage(),
                '%country%' => $this->country($row->jurisdiction->country, $locale),
            ], $locale),
            TaxRowKind::Rate, TaxRowKind::ZeroRated => $this->trans('yiggle_hive.form.receipt.tax_rate', [
                '%name%' => $name,
                '%rate%' => $row->getPercentage(),
            ], $locale),
        };
    }

    /**
     * The line under a consumer's total; an exemption is named as in the breakdown.
     */
    public function included(TaxBreakdownRow $row, string $currency, ?string $locale = null): string
    {
        $parameters = [
            '%amount%' => $this->money->format($row->taxMinor, $currency, $locale ?? \Locale::getDefault()),
            '%name%' => $this->trans('yiggle_hive.tax.in_sentence.' . $row->taxName, [], $locale),
            '%rate%' => $row->getPercentage(),
        ];

        return match ($row->kind) {
            TaxRowKind::ForeignRate => $this->trans('yiggle_hive.form.receipt.tax_included_country', [
                ...$parameters,
                '%country%' => $this->country($row->jurisdiction->country, $locale),
            ], $locale),
            TaxRowKind::Rate, TaxRowKind::ZeroRated => $this->trans('yiggle_hive.form.receipt.tax_included', $parameters, $locale),
            TaxRowKind::Exempt, TaxRowKind::ReverseCharge => $this->label($row, $locale),
        };
    }

    /**
     * @param array<string, string> $parameters
     */
    private function trans(string $key, array $parameters, ?string $locale): string
    {
        return $this->translator->trans($key, $parameters, self::DOMAIN, $locale);
    }

    private function country(string $code, ?string $locale): string
    {
        return Countries::exists($code) ? Countries::getName($code, $locale) : $code;
    }
}
