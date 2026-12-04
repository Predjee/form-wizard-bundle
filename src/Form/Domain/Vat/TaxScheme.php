<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Vat;

/**
 * Why a line carries the VAT it carries.
 *
 * @api
 */
enum TaxScheme: string
{
    /** The seller's own country and rate. */
    case Domestic = 'domestic';

    /** A consumer in another EU country, at that country's rate. */
    case OtherEuCountry = 'other_eu_country';

    /** A business with a valid VAT number in another EU country accounts for the VAT itself. */
    case ReverseCharge = 'reverse_charge';

    /** No VAT: an exempt price, or a seller who does not charge VAT. */
    case Exempt = 'exempt';

    /** A customer outside the EU. */
    case OutsideEu = 'outside_eu';
}
