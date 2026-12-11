<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\Session;

/**
 * Where the website flow keeps a visitor's answers in progress; the receipt preview reads them too.
 *
 * @internal
 */
final class SubmissionFlowSession
{
    private const string ANSWERS_PREFIX = 'hive_flow_';

    private function __construct()
    {
    }

    public static function answersKey(string $formUuid): string
    {
        return self::ANSWERS_PREFIX . $formUuid;
    }
}
