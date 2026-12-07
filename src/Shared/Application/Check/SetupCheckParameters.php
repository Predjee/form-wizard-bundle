<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Check;

/**
 * Container parameters holding framework configuration the setup checks need but the compiled container does not
 * expose; filled in by a compiler pass.
 *
 * @internal
 */
final class SetupCheckParameters
{
    public const string MESSENGER_ROUTING = 'yiggle_hive.check.messenger_routing';

    public const string MAILER_DSNS = 'yiggle_hive.check.mailer_dsns';

    /**
     * The names from before the rename to Yiggle Hive the host configuration still uses (configuration key, tags).
     */
    public const string DEPRECATED_NAMES = 'yiggle_hive.check.deprecated_names';

    private function __construct()
    {
    }
}
