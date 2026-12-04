<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;

/**
 * A rate an administrator set for a country and category from a date on (ADR 021). It is never changed: a correction
 * is a new entry, so what applied on any past date stays known. Only an entry that has not taken effect may be removed.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_tax_rates')]
#[ORM\Index(name: 'IDX_FW_TAX_RATES_LOOKUP', columns: ['country', 'category'])]
class TaxRateEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\Column(name: 'country', type: 'string', length: 2)]
        private string $country,
        #[ORM\Column(name: 'category', type: 'string', length: 20, enumType: TaxCategory::class)]
        private TaxCategory $category,
        #[ORM\Column(name: 'rate_basis_points', type: 'integer')]
        private int $rateBasisPoints,
        #[ORM\Column(name: 'valid_from', type: 'date_immutable')]
        private \DateTimeImmutable $validFrom,
        #[ORM\Column(name: 'created_by', type: 'integer', nullable: true)]
        private ?int $createdBy = null,
        ?\DateTimeImmutable $createdAt = null,
    ) {
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw new \InvalidArgumentException('A VAT country is a two-letter ISO 3166 code.');
        }
        if ($rateBasisPoints < 0 || $rateBasisPoints > 10000) {
            throw new \InvalidArgumentException('A VAT rate lies between 0 and 100%.');
        }
        if (\in_array($category, [TaxCategory::Zero, TaxCategory::Exempt], true)) {
            throw new \InvalidArgumentException('Zero and exempt have no rate to set.');
        }
        $this->validFrom = $validFrom->setTime(0, 0);
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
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

    public function getRateBasisPoints(): int
    {
        return $this->rateBasisPoints;
    }

    public function getValidFrom(): \DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function getCreatedBy(): ?int
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function hasTakenEffect(\DateTimeImmutable $now): bool
    {
        return $this->validFrom <= $now->setTime(0, 0);
    }
}
