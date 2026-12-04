<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Shop;

/**
 * How invoice numbers look: an optional prefix, optionally the year, and a running number padded to a fixed width
 * (`2027-00001`, `INV-00042`). The same rule exists in `assets/admin/commerce/invoiceNumber.js` for the live
 * preview.
 *
 * @internal
 */
final readonly class InvoiceNumberFormat
{
    public const int MIN_DIGITS = 3;

    public const int MAX_DIGITS = 8;

    public const int MAX_PREFIX_LENGTH = 12;

    public function __construct(
        public string $prefix = '',
        public bool $withYear = true,
        public int $digits = 5,
    ) {
        if (preg_match('/^[A-Za-z0-9\/._-]{0,' . self::MAX_PREFIX_LENGTH . '}$/', $prefix) !== 1) {
            throw new \InvalidArgumentException('An invoice number prefix holds up to 12 letters, digits, "-", "_", "/" or ".".');
        }
        if ($digits < self::MIN_DIGITS || $digits > self::MAX_DIGITS) {
            throw new \InvalidArgumentException('An invoice number has 3 to 8 digits.');
        }
    }

    public function format(int $sequence, \DateTimeImmutable $date): string
    {
        return $this->prefix
            . ($this->withYear ? $date->format('Y') . '-' : '')
            . str_pad((string) $sequence, $this->digits, '0', \STR_PAD_LEFT);
    }
}
