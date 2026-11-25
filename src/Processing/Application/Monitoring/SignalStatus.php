<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Application\Monitoring;

/**
 * @internal
 */
enum SignalStatus: string
{
    case Ok = 'ok';
    case Unknown = 'unknown';
    case Warning = 'warning';
    case Error = 'error';

    public function severity(): int
    {
        return match ($this) {
            self::Ok => 0,
            self::Unknown => 1,
            self::Warning => 2,
            self::Error => 3,
        };
    }
}
