<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime\EuVat;

/**
 * @internal
 */
enum VatNumberRegistration
{
    case Registered;
    case NotRegistered;
    case Unknown;
}
