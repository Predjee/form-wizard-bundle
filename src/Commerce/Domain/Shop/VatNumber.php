<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Shop;

/**
 * A VAT identification number of an EU member state in the format that state issues, with its country prefix
 * (Greece uses `EL`). Checks the format only; whether the number is registered is a VIES question.
 *
 * @internal
 */
final readonly class VatNumber
{
    private const array FORMATS = [
        'AT' => 'U\d{8}',
        'BE' => '[01]\d{9}',
        'BG' => '\d{9,10}',
        'CY' => '\d{8}[A-Z]',
        'CZ' => '\d{8,10}',
        'DE' => '\d{9}',
        'DK' => '\d{8}',
        'EE' => '\d{9}',
        'EL' => '\d{9}',
        'ES' => '[A-Z0-9]\d{7}[A-Z0-9]',
        'FI' => '\d{8}',
        'FR' => '[A-HJ-NP-Z0-9]{2}\d{9}',
        'HR' => '\d{11}',
        'HU' => '\d{8}',
        'IE' => '\d{7}[A-W][A-I]?|\d[A-Z+*]\d{5}[A-W]',
        'IT' => '\d{11}',
        'LT' => '\d{9}|\d{12}',
        'LU' => '\d{8}',
        'LV' => '\d{11}',
        'MT' => '\d{8}',
        'NL' => '\d{9}B\d{2}',
        'PL' => '\d{10}',
        'PT' => '\d{9}',
        'RO' => '[1-9]\d{1,9}',
        'SE' => '\d{10}01',
        'SI' => '\d{8}',
        'SK' => '\d{10}',
    ];

    private function __construct(
        public string $value,
    ) {
    }

    /**
     * @param string $country ISO 3166 alpha-2 code of the state that issued the number
     */
    public static function tryFrom(string $input, string $country): ?self
    {
        $prefix = $country === 'GR' ? 'EL' : $country;
        $number = strtoupper((string) preg_replace('/[\s.-]+/', '', $input));
        $format = self::FORMATS[$prefix] ?? null;
        if ($format === null || preg_match('/^' . $prefix . '(?:' . $format . ')$/', $number) !== 1) {
            return null;
        }

        return new self($number);
    }

    /**
     * A number that starts with the prefix of the state that issued it, as a customer types it.
     */
    public static function fromPrefixed(string $input): ?self
    {
        $prefix = strtoupper(substr(ltrim($input), 0, 2));

        return self::tryFrom($input, $prefix === 'EL' ? 'GR' : $prefix);
    }

    /**
     * ISO 3166 alpha-2 code of the state that issued the number.
     */
    public function country(): string
    {
        $prefix = substr($this->value, 0, 2);

        return $prefix === 'EL' ? 'GR' : $prefix;
    }

    /**
     * The national part VIES asks for, without the prefix.
     */
    public function nationalNumber(): string
    {
        return substr($this->value, 2);
    }

    /**
     * @return list<string> ISO 3166 alpha-2 codes of the states whose numbers are known
     */
    public static function countries(): array
    {
        return array_map(static fn (string $prefix): string => $prefix === 'EL' ? 'GR' : $prefix, array_keys(self::FORMATS));
    }
}
