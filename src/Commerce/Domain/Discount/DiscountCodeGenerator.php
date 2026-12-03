<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Discount;

/**
 * Random codes for a series: no look-alike characters (0/O, 1/I/L) and a cryptographically secure source.
 *
 * @internal
 */
final readonly class DiscountCodeGenerator
{
    public const string ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    // 31^9 is about 2^44.6: at least 40 bits after the prefix, so guessing stays out of reach of the attempt limit.
    public const int MIN_LENGTH = 9;

    public const int MAX_LENGTH = 20;

    public const int DEFAULT_LENGTH = 10;

    public const int MAX_PREFIX_LENGTH = 20;

    /**
     * Upper case; letters, digits and dashes only, so a prefix never breaks a mail merge or a URL.
     *
     * @throws \InvalidArgumentException
     */
    public static function normalizePrefix(string $prefix): string
    {
        $prefix = mb_strtoupper(trim($prefix));
        if (preg_match('/^[A-Z0-9-]{0,' . self::MAX_PREFIX_LENGTH . '}$/', $prefix) !== 1) {
            throw new \InvalidArgumentException(\sprintf('A prefix has at most %d letters, digits or dashes.', self::MAX_PREFIX_LENGTH));
        }

        return $prefix;
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function generate(string $prefix = '', int $length = self::DEFAULT_LENGTH): string
    {
        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw new \InvalidArgumentException(\sprintf('A code is %d to %d characters long.', self::MIN_LENGTH, self::MAX_LENGTH));
        }

        $last = \strlen(self::ALPHABET) - 1;
        $code = self::normalizePrefix($prefix);
        for ($i = 0; $i < $length; ++$i) {
            $code .= self::ALPHABET[random_int(0, $last)];
        }

        return $code;
    }
}
