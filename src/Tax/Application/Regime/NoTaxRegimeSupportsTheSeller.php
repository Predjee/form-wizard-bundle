<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime;

use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;

/**
 * @internal
 */
final class NoTaxRegimeSupportsTheSeller extends \RuntimeException
{
    public function __construct(TaxJurisdiction $seller)
    {
        parent::__construct(\sprintf('No tax regime supports a seller in "%s".', $seller->code()));
    }
}
