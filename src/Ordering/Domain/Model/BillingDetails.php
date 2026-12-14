<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * Who the invoice is made out to beyond tax: the person's name, the street, postal code and city they gave, and a
 * business buyer's own reference. Each part is null when the form did not ask it.
 *
 * @internal
 */
#[ORM\Embeddable]
final readonly class BillingDetails
{
    public const int MAX_NAME_LENGTH = 160;

    public const int MAX_STREET_LENGTH = 160;

    public const int MAX_POSTAL_CODE_LENGTH = 20;

    public const int MAX_CITY_LENGTH = 80;

    public const int MAX_REFERENCE_LENGTH = 100;

    public function __construct(
        #[ORM\Column(name: 'name', type: 'string', length: self::MAX_NAME_LENGTH, nullable: true)]
        public ?string $name = null,
        #[ORM\Column(name: 'street', type: 'string', length: self::MAX_STREET_LENGTH, nullable: true)]
        public ?string $street = null,
        #[ORM\Column(name: 'postal_code', type: 'string', length: self::MAX_POSTAL_CODE_LENGTH, nullable: true)]
        public ?string $postalCode = null,
        #[ORM\Column(name: 'city', type: 'string', length: self::MAX_CITY_LENGTH, nullable: true)]
        public ?string $city = null,
        #[ORM\Column(name: 'reference', type: 'string', length: self::MAX_REFERENCE_LENGTH, nullable: true)]
        public ?string $reference = null,
    ) {
        self::assertText($name, self::MAX_NAME_LENGTH, 'name');
        self::assertText($street, self::MAX_STREET_LENGTH, 'street');
        self::assertText($postalCode, self::MAX_POSTAL_CODE_LENGTH, 'postal code');
        self::assertText($city, self::MAX_CITY_LENGTH, 'city');
        self::assertText($reference, self::MAX_REFERENCE_LENGTH, 'reference');
    }

    private static function assertText(?string $value, int $limit, string $what): void
    {
        if ($value !== null && ($value === '' || mb_strlen($value) > $limit)) {
            throw new \InvalidArgumentException(\sprintf('A billing %s holds 1 to %d characters.', $what, $limit));
        }
    }
}
