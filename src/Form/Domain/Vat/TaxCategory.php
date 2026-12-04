<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Vat;

/**
 * The kind of VAT a price falls under; the rate follows from the country and the date (ADR 021).
 *
 * @api
 */
enum TaxCategory: string
{
    case Standard = 'standard';
    case Reduced = 'reduced';
    case SecondReduced = 'reduced_2';
    case Zero = 'zero';
    case Exempt = 'exempt';

    /**
     * Reads a price field's `vatRate` setting. The 0.5 values `21`, `9` and `0` are read until 2.0.
     */
    public static function fromConfig(mixed $value): ?self
    {
        if (! \is_string($value) && ! \is_int($value)) {
            return null;
        }

        return match ((string) $value) {
            '21' => self::Standard,
            '9' => self::Reduced,
            '0' => self::Zero,
            default => self::tryFrom((string) $value),
        };
    }
}
