<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Tax;

/**
 * What the EU VAT register says about a number, or that it could not say.
 *
 * @internal
 */
enum VatNumberRegistration
{
    case Registered;
    case NotRegistered;
    case Unknown;
}
