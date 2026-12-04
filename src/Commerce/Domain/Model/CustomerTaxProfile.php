<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\VatNumber;

/**
 * Who bought, as far as VAT is concerned (ADR 019): the customer's country (ISO 3166 alpha-2, null for the seller's
 * own country), whether they buy as a business, the company name and VAT number they gave, and how far that number was
 * checked.
 *
 * @api
 */
#[ORM\Embeddable]
final readonly class CustomerTaxProfile
{
    public function __construct(
        #[ORM\Column(name: 'country', type: 'string', length: 2, nullable: true)]
        public ?string $country = null,
        #[ORM\Column(name: 'business', type: 'boolean', options: [
            'default' => false,
        ])]
        public bool $business = false,
        #[ORM\Column(name: 'company_name', type: 'string', length: 255, nullable: true)]
        public ?string $companyName = null,
        #[ORM\Column(name: 'vat_number', type: 'string', length: 20, nullable: true)]
        public ?string $vatNumber = null,
        #[ORM\Column(name: 'vat_number_check', type: 'string', length: 20, enumType: VatNumberCheck::class, options: [
            'default' => 'format_only',
        ])]
        public VatNumberCheck $vatNumberCheck = VatNumberCheck::FormatOnly,
    ) {
        if ($country !== null && preg_match('/^[A-Z]{2}$/D', $country) !== 1) {
            throw new \InvalidArgumentException('A customer country is a two-letter ISO 3166 code.');
        }
        if ($vatNumber !== null && \strlen($vatNumber) > 20) {
            throw new \InvalidArgumentException('A VAT number has at most 20 characters.');
        }
    }

    /**
     * Whether a reverse charge may apply: a business with a number issued by its own country that VIES did not leave
     * unchecked.
     */
    public function hasValidVatNumber(): bool
    {
        if (! $this->business || $this->vatNumber === null || ! $this->vatNumberCheck->allowsReverseCharge()) {
            return false;
        }

        return VatNumber::fromPrefixed($this->vatNumber)?->country() === $this->country;
    }

    public function isVatNumberPending(): bool
    {
        return $this->business && $this->vatNumber !== null && $this->vatNumberCheck === VatNumberCheck::Pending;
    }
}
