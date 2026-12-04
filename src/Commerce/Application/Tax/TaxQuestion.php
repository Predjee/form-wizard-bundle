<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Tax;

use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;

/**
 * Everything a tax decision depends on. Countries are ISO 3166 alpha-2 codes; a null customer country means the
 * customer buys in the seller's country.
 *
 * @api
 */
final readonly class TaxQuestion
{
    public function __construct(
        public TaxCategory $category,
        public string $sellerCountry,
        public \DateTimeImmutable $date,
        public bool $sellerChargesVat = true,
        public ?string $customerCountry = null,
        public bool $business = false,
        public bool $validVatNumber = false,
    ) {
    }
}
