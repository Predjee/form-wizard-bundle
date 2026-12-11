<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * Who bought, as far as tax is concerned: where the customer is (null country for the seller's own country), whether
 * they buy as a business, the company name and tax id they gave, and how far that id was checked.
 *
 * @api
 * @experimental
 */
#[ORM\Embeddable]
final readonly class CustomerTaxProfile
{
    public const int MAX_TAX_ID_LENGTH = 20;

    public function __construct(
        #[ORM\Column(name: 'country', type: 'string', length: 2, nullable: true)]
        public ?string $country = null,
        #[ORM\Column(name: 'business', type: 'boolean', options: [
            'default' => false,
        ])]
        public bool $business = false,
        #[ORM\Column(name: 'company_name', type: 'string', length: 255, nullable: true)]
        public ?string $companyName = null,
        #[ORM\Column(name: 'tax_id', type: 'string', length: 20, nullable: true)]
        public ?string $taxId = null,
        #[ORM\Column(name: 'tax_id_check', type: 'string', length: 20, enumType: TaxIdCheck::class, options: [
            'default' => 'not_given',
        ])]
        public TaxIdCheck $taxIdCheck = TaxIdCheck::NotGiven,
        #[ORM\Column(name: 'subdivision', type: 'string', length: 3, nullable: true)]
        public ?string $subdivision = null,
        #[ORM\Column(name: 'postal_code', type: 'string', length: 20, nullable: true)]
        public ?string $postalCode = null,
    ) {
        if ($country !== null) {
            new TaxAddress($country, $subdivision, $postalCode);
        } elseif ($subdivision !== null || $postalCode !== null) {
            throw new \InvalidArgumentException('A subdivision or postal code needs the country it lies in.');
        }
        if ($taxId !== null && ($taxId === '' || \strlen($taxId) > self::MAX_TAX_ID_LENGTH)) {
            throw new \InvalidArgumentException('A tax id holds 1 to 20 characters.');
        }
        if (($taxId === null) !== ($taxIdCheck === TaxIdCheck::NotGiven)) {
            throw new \InvalidArgumentException('A tax id has a check other than "not given", and only a tax id has.');
        }
    }

    /**
     * Where the customer is, or null when they buy in the seller's own country.
     */
    public function address(): ?TaxAddress
    {
        return $this->country === null ? null : new TaxAddress($this->country, $this->subdivision, $this->postalCode);
    }

    /**
     * A business tax id the register could not answer for yet: the order was decided without relying on it.
     */
    public function isTaxIdCheckPending(): bool
    {
        return $this->business && $this->taxIdCheck === TaxIdCheck::Unavailable;
    }
}
