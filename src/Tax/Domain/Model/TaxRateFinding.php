<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * What the weekly check found different from the official rates of one member state. A finding is advice: nothing in
 * it is charged until an administrator adds a rate.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_tax_rate_findings')]
final class TaxRateFinding
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    private ?int $id = null;

    /**
     * @param list<int> $officialRates official rates in basis points: the one that applies for a standard rate, the
     *                                 ones listed for an ambiguous or a reduced rate
     */
    public function __construct(
        #[ORM\Column(name: 'country', type: 'string', length: 2)]
        private string $country,
        #[ORM\Column(name: 'category', type: 'string', length: 20, enumType: TaxCategory::class)]
        private TaxCategory $category,
        #[ORM\Column(name: 'kind', type: 'string', length: 30, enumType: TaxRateFindingKind::class)]
        private TaxRateFindingKind $kind,
        #[ORM\Column(name: 'applies_on', type: 'date_immutable')]
        private \DateTimeImmutable $appliesOn,
        #[ORM\Column(name: 'official_rates', type: 'json')]
        private array $officialRates,
        #[ORM\Column(name: 'shop_rate_basis_points', type: 'integer', nullable: true)]
        private ?int $shopRateBasisPoints,
        #[ORM\Column(name: 'found_at', type: 'datetime_immutable')]
        private \DateTimeImmutable $foundAt,
    ) {
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw new \InvalidArgumentException('A VAT country is a two-letter ISO 3166 code.');
        }
        if ($officialRates === []) {
            throw new \InvalidArgumentException('A finding names at least one official rate.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCountry(): string
    {
        return $this->country;
    }

    public function getCategory(): TaxCategory
    {
        return $this->category;
    }

    public function getKind(): TaxRateFindingKind
    {
        return $this->kind;
    }

    public function getAppliesOn(): \DateTimeImmutable
    {
        return $this->appliesOn;
    }

    /**
     * @return list<int>
     */
    public function getOfficialRates(): array
    {
        return $this->officialRates;
    }

    public function getShopRateBasisPoints(): ?int
    {
        return $this->shopRateBasisPoints;
    }

    public function getFoundAt(): \DateTimeImmutable
    {
        return $this->foundAt;
    }

    /**
     * Only an unambiguous standard rate can be taken over as it is; a reduced rate needs the administrator's choice.
     */
    public function canBeAdded(): bool
    {
        return $this->kind === TaxRateFindingKind::StandardDiffers;
    }

    /**
     * Two findings saying the same thing, so a repeated check keeps the first.
     */
    public function sameAs(self $other): bool
    {
        return [$this->country, $this->category, $this->kind, $this->appliesOn->format('Y-m-d'), $this->officialRates, $this->shopRateBasisPoints]
            === [$other->country, $other->category, $other->kind, $other->appliesOn->format('Y-m-d'), $other->officialRates, $other->shopRateBasisPoints];
    }
}
