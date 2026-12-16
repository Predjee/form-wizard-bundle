<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime;

use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Tax\Domain\Model\TaxIdCheck;

/**
 * Written the way the tax office writes it.
 *
 * @api
 */
final readonly class CheckedTaxId
{
    public function __construct(
        public string $value,
        public TaxIdCheck $check,
    ) {
        if ($value === '' || \strlen($value) > CustomerTaxProfile::MAX_TAX_ID_LENGTH) {
            throw new \InvalidArgumentException('A tax id holds 1 to 20 characters.');
        }
        if ($check === TaxIdCheck::NotGiven) {
            throw new \InvalidArgumentException('A checked tax id was given.');
        }
    }
}
