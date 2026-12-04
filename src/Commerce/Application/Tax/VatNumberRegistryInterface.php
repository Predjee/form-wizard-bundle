<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Tax;

use Yiggle\FormWizardBundle\Commerce\Domain\Shop\VatNumber;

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
