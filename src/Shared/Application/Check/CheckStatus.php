<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Application\Check;

/**
 * @internal
 */
enum CheckStatus: string
{
    case Ok = 'ok';
    case Skipped = 'skipped';
    case Warning = 'warning';
    case Error = 'error';

    public function fails(bool $strict): bool
    {
        return $this === self::Error || ($strict && $this === self::Warning);
    }
}
