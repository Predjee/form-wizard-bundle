<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Check;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Each context contributes its own checks, so a disabled one is not checked.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface SetupCheckInterface
{
    public const string TAG = 'yiggle_hive.setup_check';

    /**
     * @return list<CheckResult>
     */
    public function check(): array;
}
