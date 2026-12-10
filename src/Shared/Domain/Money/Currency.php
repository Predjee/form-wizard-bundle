<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Domain\Money;

/**
 * An ISO 4217 currency and its minor unit: how many decimals an amount has (2 for the euro, 0 for the yen, 3 for the
 * Kuwaiti dinar). Amounts are stored as whole minor units; this turns them into decimals and back, without floats.
 *
 * @api
 */
final readonly class Currency
{
    /**
     * Currencies whose minor unit is not two decimals, as CLDR (and so Symfony Intl) counts them.
     */
    private const array FRACTION_DIGITS = [
        'ADP' => 0,
        'AFN' => 0,
        'ALL' => 0,
        'BIF' => 0,
        'BYR' => 0,
        'CLP' => 0,
        'COP' => 0,
        'DJF' => 0,
        'ESP' => 0,
        'GNF' => 0,
        'HUF' => 0,
        'IDR' => 0,
        'IQD' => 0,
        'IRR' => 0,
        'ISK' => 0,
        'ITL' => 0,
        'JPY' => 0,
        'KMF' => 0,
        'KPW' => 0,
        'KRW' => 0,
        'LAK' => 0,
        'LBP' => 0,
        'LUF' => 0,
        'MGA' => 0,
        'MGF' => 0,
        'MMK' => 0,
        'MRO' => 0,
        'PYG' => 0,
        'RWF' => 0,
        'SLL' => 0,
        'SOS' => 0,
        'STD' => 0,
        'SYP' => 0,
        'TMM' => 0,
        'TRL' => 0,
        'UGX' => 0,
        'UYI' => 0,
        'VND' => 0,
        'VUV' => 0,
        'XAF' => 0,
        'XOF' => 0,
        'XPF' => 0,
        'YER' => 0,
        'ZMK' => 0,
        'ZWD' => 0,
        'BHD' => 3,
        'JOD' => 3,
        'KWD' => 3,
        'LYD' => 3,
        'OMR' => 3,
        'TND' => 3,
        'CLF' => 4,
        'UYW' => 4,
    ];

    public int $fractionDigits;

    private function __construct(
        public string $code,
    ) {
        $this->fractionDigits = self::FRACTION_DIGITS[$code] ?? 2;
    }

    public static function of(string $code): self
    {
        $code = strtoupper(trim($code));
        if (preg_match('/^[A-Z]{3}$/D', $code) !== 1) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not an ISO 4217 currency code.', $code));
        }

        return new self($code);
    }

    /**
     * An amount as people type it ("12.50", "12,5", "€ 1000", 12) in whole minor units, rounded half away from zero
     * beyond the currency's decimals; anything else is zero.
     */
    public function toMinor(mixed $decimal): int
    {
        return $this->toMinorWith($decimal, $this->fractionDigits);
    }

    /**
     * Whether an amount as typed is more than zero, in any currency.
     */
    public static function isPositive(mixed $decimal): bool
    {
        return new self('XXX')->toMinorWith($decimal, 8) > 0;
    }

    /**
     * Whole minor units as a decimal with the currency's decimals and a dot: `12.50`, `1000`, `1.250`.
     */
    public function toDecimal(int $minor): string
    {
        $digits = str_pad((string) abs($minor), $this->fractionDigits + 1, '0', \STR_PAD_LEFT);
        $whole = $this->fractionDigits === 0 ? $digits : substr($digits, 0, -$this->fractionDigits);
        $decimal = $this->fractionDigits === 0 ? $whole : $whole . '.' . substr($digits, -$this->fractionDigits);

        return ($minor < 0 ? '-' : '') . $decimal;
    }

    private function toMinorWith(mixed $decimal, int $digits): int
    {
        if (\is_int($decimal)) {
            $decimal = (string) $decimal;
        } elseif (\is_float($decimal)) {
            $decimal = number_format($decimal, $digits + 2, '.', '');
        }
        if (! \is_string($decimal)) {
            return 0;
        }
        $normalised = str_replace(',', '.', preg_replace('/[^0-9.,-]/', '', $decimal) ?? '');
        if (preg_match('/^(-?)(\d*)(?:\.(\d*))?$/D', $normalised, $parts) !== 1 || ($parts[2] === '' && ($parts[3] ?? '') === '')) {
            return 0;
        }

        $fraction = $parts[3] ?? '';
        $kept = str_pad(substr($fraction, 0, $digits), $digits, '0');
        $minor = (int) (($parts[2] === '' ? '0' : $parts[2]) . $kept);
        if (((int) ($fraction[$digits] ?? '0')) >= 5) {
            ++$minor;
        }

        return $parts[1] === '-' ? -$minor : $minor;
    }
}
