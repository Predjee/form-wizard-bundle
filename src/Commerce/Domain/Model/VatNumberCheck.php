<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

/**
 * How far a customer's VAT number was checked: its format only (the shop does not ask VIES), confirmed by VIES, or
 * still to be checked because VIES could not answer when the order was placed.
 *
 * @api
 */
enum VatNumberCheck: string
{
    case FormatOnly = 'format_only';
    case Confirmed = 'confirmed';
    case Pending = 'pending';

    public function allowsReverseCharge(): bool
    {
        return $this !== self::Pending;
    }
}
