<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Domain\Model;

/**
 * A tax rate as an administrator types it ("21", "5.5", "8,875") and in parts per million, without floats.
 *
 * @internal
 */
final class TaxRatePercentage
{
    private const int PPM_PER_PERCENT = 10000;

    private const int MAX_PPM = 100 * self::PPM_PER_PERCENT;

    private function __construct()
    {
    }

    /**
     * @return int|null parts per million, null for anything but a percentage from 0 to 100 with at most four decimals
     */
    public static function toPpm(mixed $percentage): ?int
    {
        if (\is_int($percentage)) {
            $percentage = (string) $percentage;
        }
        if (! \is_string($percentage) || preg_match('/^(\d{1,3})(?:[.,](\d{1,4}))?$/', trim($percentage), $parts) !== 1) {
            return null;
        }

        $ppm = (int) $parts[1] * self::PPM_PER_PERCENT + (int) str_pad($parts[2] ?? '', 4, '0');

        return $ppm <= self::MAX_PPM ? $ppm : null;
    }

    public static function fromPpm(int $ppm): string
    {
        $fraction = rtrim(str_pad((string) ($ppm % self::PPM_PER_PERCENT), 4, '0', \STR_PAD_LEFT), '0');

        return intdiv($ppm, self::PPM_PER_PERCENT) . ($fraction === '' ? '' : '.' . $fraction);
    }

    public static function fromBasisPoints(int $basisPoints): string
    {
        return self::fromPpm($basisPoints * 100);
    }
}
