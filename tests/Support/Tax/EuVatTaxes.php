<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Tax;

use Yiggle\Hive\Tax\Application\Regime\EuVat\EuVatRegime;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;
use Yiggle\Hive\Tax\Application\Regime\TaxRegimeRegistry;

/**
 * A Dutch seller charging VAT, with the bundled rates.
 */
final class EuVatTaxes
{
    public static function quoter(): TaxQuoter
    {
        return new TaxQuoter(new TaxRegimeRegistry([new EuVatRegime()]));
    }
}
