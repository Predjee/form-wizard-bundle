<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime\EuVat;

use Yiggle\Hive\Tax\Domain\Model\VatNumber;

/**
 * The EU VAT register (VIES). An implementation never throws: a register that is down, slow or asked too often answers
 * {@see VatNumberRegistration::Unknown}.
 *
 * @internal
 */
interface VatNumberRegistryInterface
{
    public function lookup(VatNumber $number): VatNumberRegistration;
}
