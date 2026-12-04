<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Commerce;

use Yiggle\FormWizardBundle\Commerce\Application\Tax\VatNumberRegistration;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\VatNumberRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\VatNumber;

/**
 * The EU VAT register in tests: knows the numbers it is told about, and answers Unknown while it is "down".
 */
final class FakeVatNumberRegistry implements VatNumberRegistryInterface
{
    public bool $down = false;

    /**
     * @var list<string>
     */
    public array $lookups = [];

    /**
     * @param list<string> $registered
     */
    public function __construct(
        public array $registered = [],
    ) {
    }

    #[\Override]
    public function lookup(VatNumber $number): VatNumberRegistration
    {
        $this->lookups[] = $number->value;
        if ($this->down) {
            return VatNumberRegistration::Unknown;
        }

        return \in_array($number->value, $this->registered, true) ? VatNumberRegistration::Registered : VatNumberRegistration::NotRegistered;
    }
}
