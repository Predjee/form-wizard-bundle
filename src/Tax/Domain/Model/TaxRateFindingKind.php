<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Domain\Model;

/**
 * @internal
 */
enum TaxRateFindingKind: string
{
    /**
     * The official standard rate on a day differs from the one the shop would charge.
     */
    case StandardDiffers = 'standard_differs';

    /**
     * The official source lists more than one standard rate for the same day.
     */
    case StandardAmbiguous = 'standard_ambiguous';

    /**
     * A reduced rate the shop would charge is none of the official reduced rates on that day.
     */
    case ReducedNotOfficial = 'reduced_not_official';
}
