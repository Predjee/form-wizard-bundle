<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Domain\Tax;

/**
 * Where a tax applies: a country (ISO 3166-1 alpha-2), optionally one of its subdivisions (the ISO 3166-2 part after
 * the hyphen, `CA` in `US-CA`) and a locality a tax regime defines, such as a county or city. Its code reads
 * `NL`, `US-CA` or `US-CA:LOS_ANGELES`.
 *
 * @api
 */
final readonly class TaxJurisdiction
{
    public const int MAX_CODE_LENGTH = 32;

    private function __construct(
        public string $country,
        public ?string $subdivision,
        public ?string $locality,
    ) {
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw new \InvalidArgumentException('A tax jurisdiction starts with a two-letter ISO 3166 country code.');
        }
        if ($subdivision !== null && preg_match('/^[A-Z0-9]{1,3}$/', $subdivision) !== 1) {
            throw new \InvalidArgumentException('A subdivision is the ISO 3166-2 code after the hyphen.');
        }
        if ($locality !== null && ($subdivision === null || preg_match('/^[A-Z0-9_]{1,20}$/', $locality) !== 1)) {
            throw new \InvalidArgumentException('A locality lies in a subdivision and holds up to 20 letters, digits or _.');
        }
    }

    public static function country(string $country): self
    {
        return new self($country, null, null);
    }

    public static function subdivision(string $country, string $subdivision, ?string $locality = null): self
    {
        return new self($country, $subdivision, $locality);
    }

    /**
     * @throws \InvalidArgumentException when the code is not one `code()` returns
     */
    public static function fromCode(string $code): self
    {
        if (preg_match('/^([A-Z]{2})(?:-([A-Z0-9]{1,3})(?::([A-Z0-9_]{1,20}))?)?$/', $code, $parts) !== 1) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a tax jurisdiction code.', $code));
        }

        return new self($parts[1], ($parts[2] ?? '') === '' ? null : $parts[2], ($parts[3] ?? '') === '' ? null : $parts[3]);
    }

    public function code(): string
    {
        $code = $this->country;
        if ($this->subdivision !== null) {
            $code .= '-' . $this->subdivision;
        }
        if ($this->locality !== null) {
            $code .= ':' . $this->locality;
        }

        return $code;
    }

    public function equals(self $other): bool
    {
        return $this->code() === $other->code();
    }
}
