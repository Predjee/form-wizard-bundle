<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime\EuVat;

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
