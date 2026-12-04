<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Shop;

/**
 * An international bank account number with a valid ISO 13616 check (mod 97), stored without spaces.
 *
 * @internal
 */
final readonly class Iban
{
    private function __construct(
        public string $value,
    ) {
    }

    public static function tryFrom(string $input): ?self
    {
        $iban = strtoupper((string) preg_replace('/[\s.-]+/', '', $input));
        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) !== 1 || ! self::hasValidChecksum($iban)) {
            return null;
        }

        return new self($iban);
    }

    /**
     * In groups of four, the way it is printed on an invoice.
     */
    public function formatted(): string
    {
        return implode(' ', str_split($this->value, 4));
    }

    private static function hasValidChecksum(string $iban): bool
    {
        $digits = '';
        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $character) {
            $digits .= ctype_digit($character) ? $character : (string) (\ord($character) - 55);
        }

        // Piecewise, because the number is far larger than an integer.
        $remainder = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder . $chunk) % 97;
        }

        return $remainder === 1;
    }
}
