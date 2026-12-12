<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Tax;

use Yiggle\Hive\Tax\Application\Regime\EuVat\VatNumberRegistration;
use Yiggle\Hive\Tax\Application\Regime\EuVat\VatNumberRegistryInterface;
use Yiggle\Hive\Tax\Domain\Model\VatNumber;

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
