<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

/**
 * Who buys through a paying form: the answer to "Who buys?" on the Payment tab.
 *
 * @api
 */
enum Buyers: string
{
    case Consumers = 'consumers';
    case ConsumersAndBusinesses = 'consumers_and_businesses';
    case Businesses = 'businesses';

    public function includesBusinesses(): bool
    {
        return $this !== self::Consumers;
    }
}
