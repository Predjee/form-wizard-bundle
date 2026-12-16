<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Shop;

/**
 * Where a party receives e-invoices over Peppol: an ISO 6523 scheme code and the id within it, written as
 * `0106:12345678`.
 *
 * @internal
 */
final readonly class ElectronicAddress
{
    public const int MAX_LENGTH = 64;

    private const string DUTCH_CHAMBER_OF_COMMERCE = '0106';

    private const string BELGIAN_ENTERPRISE_NUMBER = '0208';

    private function __construct(
        public string $scheme,
        public string $id,
    ) {
    }

    /**
     * Reads `scheme:id`, as an accountant or Peppol access point gives it; null when it is not one.
     */
    public static function tryFrom(string $value): ?self
    {
        $value = strtoupper(preg_replace('/\s+/', '', $value) ?? '');
        if (\strlen($value) > self::MAX_LENGTH || preg_match('/^(\d{4}):([A-Z0-9][A-Z0-9.\-_]*)$/D', $value, $parts) !== 1) {
            return null;
        }

        return new self($parts[1], $parts[2]);
    }

    /**
     * The address a seller has without asking: the Dutch chamber of commerce number, or the Belgian enterprise number
     * (also inside a Belgian VAT number). Null elsewhere.
     */
    public static function derivedFor(string $country, ?string $chamberOfCommerceNumber, ?string $taxNumber): ?self
    {
        $registration = preg_replace('/\D/', '', $chamberOfCommerceNumber ?? '') ?? '';

        return match ($country) {
            'NL' => \strlen($registration) === 8 ? new self(self::DUTCH_CHAMBER_OF_COMMERCE, $registration) : null,
            'BE' => self::belgianEnterpriseNumber($registration, $taxNumber),
            default => null,
        };
    }

    public function toString(): string
    {
        return $this->scheme . ':' . $this->id;
    }

    private static function belgianEnterpriseNumber(string $registration, ?string $taxNumber): ?self
    {
        foreach ([$registration, preg_replace('/\D/', '', $taxNumber ?? '') ?? ''] as $digits) {
            if (\strlen($digits) === 10) {
                return new self(self::BELGIAN_ENTERPRISE_NUMBER, $digits);
            }
        }

        return null;
    }
}
