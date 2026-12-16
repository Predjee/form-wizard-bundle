<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Domain\Model;

/**
 * Each part as the customer gave it.
 *
 * @api
 */
final readonly class TaxAddress
{
    public const int MAX_POSTAL_CODE_LENGTH = 20;

    public function __construct(
        public string $country,
        public ?string $subdivision = null,
        public ?string $postalCode = null,
    ) {
        if (preg_match('/^[A-Z]{2}$/D', $country) !== 1) {
            throw new \InvalidArgumentException('A tax address starts with a two-letter ISO 3166 country code.');
        }
        if ($subdivision !== null && preg_match('/^[A-Z0-9]{1,3}$/D', $subdivision) !== 1) {
            throw new \InvalidArgumentException('A subdivision is the ISO 3166-2 code after the hyphen.');
        }
        if ($postalCode !== null && ($postalCode === '' || mb_strlen($postalCode) > self::MAX_POSTAL_CODE_LENGTH)) {
            throw new \InvalidArgumentException('A postal code holds 1 to 20 characters.');
        }
    }
}
