<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings;

/**
 * Read-only facts about the form that the mail settings show or hide by; read by
 * {@see AdminMailSection::read()}, never written.
 *
 * @internal
 */
final class MailFormFacts
{
    public const string COSTS_MONEY = 'costsMoney';

    public const string VARIABLES = 'mailVariables';

    public const string RECEIPT_APPLIES = self::COSTS_MONEY . ' == true';
}
