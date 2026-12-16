<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Check;

use Symfony\Component\DependencyInjection\ContainerBuilder;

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

    public const string QUEUED_MESSAGES = 'yiggle_hive.check.queued_messages';

    private function __construct()
    {
    }

    /**
     * Each context names the messages it dispatches that must not run inside the web request.
     *
     * @param class-string ...$messages
     */
    public static function addQueuedMessages(ContainerBuilder $builder, string ...$messages): void
    {
        $queued = $builder->hasParameter(self::QUEUED_MESSAGES) ? $builder->getParameter(self::QUEUED_MESSAGES) : [];
        $builder->setParameter(self::QUEUED_MESSAGES, [...(\is_array($queued) ? $queued : []), ...$messages]);
    }
}
