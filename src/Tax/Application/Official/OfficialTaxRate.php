<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Official;

/**
 * One rate as an official source publishes it: a member state's standard rate or one of its reduced rates, from the
 * day it applies. A reduced rate may name what it is for (`BOOKS`, `REGION`, `TEMPORARY`).
 *
 * @api
 * @experimental
 */
final readonly class OfficialTaxRate
{
    public function __construct(
        public string $country,
        public OfficialRateType $type,
        public int $rateBasisPoints,
        public \DateTimeImmutable $since,
        public ?string $category = null,
    ) {
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw new \InvalidArgumentException('A country is a two-letter ISO 3166 code.');
        }
        if ($rateBasisPoints < 0 || $rateBasisPoints > 10000) {
            throw new \InvalidArgumentException('A VAT rate lies between 0 and 100%.');
        }
    }
}
