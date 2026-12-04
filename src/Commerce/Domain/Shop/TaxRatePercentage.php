<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Shop;

/**
 * A VAT rate as an administrator types it ("21", "5.5" or "5,5") and as basis points, without floats.
 *
 * @internal
 */
final class TaxRatePercentage
{
    private const int MAX_BASIS_POINTS = 10000;

    private function __construct()
    {
    }

    /**
     * @return int|null basis points, null for anything but a percentage from 0 to 100 with at most two decimals
     */
    public static function toBasisPoints(mixed $percentage): ?int
    {
        if (\is_int($percentage)) {
            $percentage = (string) $percentage;
        }
        if (! \is_string($percentage) || preg_match('/^(\d{1,3})(?:[.,](\d{1,2}))?$/', trim($percentage), $parts) !== 1) {
            return null;
        }

        $basisPoints = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');

        return $basisPoints <= self::MAX_BASIS_POINTS ? $basisPoints : null;
    }

    public static function fromBasisPoints(int $basisPoints): string
    {
        $fraction = rtrim(str_pad((string) ($basisPoints % 100), 2, '0', \STR_PAD_LEFT), '0');

        return intdiv($basisPoints, 100) . ($fraction === '' ? '' : '.' . $fraction);
    }
}
