<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

/**
 * Where the customers of a paying form live: the answer to "Where are your customers?" on the Payment tab.
 *
 * @api
 */
enum SalesRegion: string
{
    case HomeCountry = 'home_country';
    case EuropeanUnion = 'eu';
}
