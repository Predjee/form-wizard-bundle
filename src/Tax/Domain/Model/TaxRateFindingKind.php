<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Domain\Model;

/**
 * @internal
 */
enum TaxRateFindingKind: string
{
    case StandardDiffers = 'standard_differs';

    case StandardAmbiguous = 'standard_ambiguous';

    case ReducedNotOfficial = 'reduced_not_official';
}
