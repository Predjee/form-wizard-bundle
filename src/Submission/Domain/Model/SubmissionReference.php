<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Model;

/**
 * The short code a person reads out or types to find their submission, such as `K7M4-Q2XP`. Random rather than a
 * sequence, so it does not reveal how many people registered; the alphabet leaves out look-alikes (0/O, 1/I/L, U/V).
 *
 * @internal
 */
final readonly class SubmissionReference implements \Stringable
{
    public const int LENGTH = 9;

    private const string ALPHABET = '23456789ABCDEFGHJKMNPQRSTWXYZ';

    private const int GROUP = 4;

    private function __construct(
        public string $value,
    ) {
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->value;
    }

    public static function generate(): self
    {
        $characters = '';
        for ($i = 0; $i < 2 * self::GROUP; ++$i) {
            $characters .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
        }

        return new self(substr($characters, 0, self::GROUP) . '-' . substr($characters, self::GROUP));
    }

    /**
     * The reference a person typed, in any case and with or without the dash; null when it cannot be one.
     */
    public static function normalize(string $typed): ?string
    {
        $characters = strtoupper(str_replace(['-', ' '], '', trim($typed)));
        if (\strlen($characters) !== 2 * self::GROUP || strspn($characters, self::ALPHABET) !== 2 * self::GROUP) {
            return null;
        }

        return substr($characters, 0, self::GROUP) . '-' . substr($characters, self::GROUP);
    }
}
