<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings;

/**
 * @internal
 */
final class MailFormFacts
{
    public const string COSTS_MONEY = 'costsMoney';

    public const string VARIABLES = 'mailVariables';

    public const string RECEIPT_APPLIES = self::COSTS_MONEY . ' == true';
}
