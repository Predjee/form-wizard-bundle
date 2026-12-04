<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

/**
 * Where an order stands with its payment. An order on a form that collects no payment stays placed.
 *
 * @api
 */
enum OrderState: string
{
    case Placed = 'placed';
    case Paid = 'paid';
    case Cancelled = 'cancelled';
}
