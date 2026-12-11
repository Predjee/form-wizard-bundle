<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Model;

/**
 * What the inbox search looks through: words as the editor reads them, lower-cased and separated by single spaces.
 *
 * @internal
 */
final readonly class SearchText
{
    /**
     * Bounds what one submission stores; the answers to a long form fit many times over.
     */
    public const int MAX_BYTES = 65535;

    private function __construct(
        public string $value,
    ) {
    }

    public static function of(string ...$parts): self
    {
        $words = preg_split('/\s+/u', mb_strtolower(implode(' ', $parts)), -1, \PREG_SPLIT_NO_EMPTY) ?: [];

        return new self(mb_strcut(implode(' ', $words), 0, self::MAX_BYTES));
    }

    public static function none(): self
    {
        return new self('');
    }

    public function and(self $other): self
    {
        return self::of($this->value, $other->value);
    }
}
