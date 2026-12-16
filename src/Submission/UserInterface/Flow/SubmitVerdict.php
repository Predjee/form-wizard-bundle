<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Flow;

/**
 * @internal
 */
enum SubmitVerdict
{
    case Accepted;
    case CaptchaFailed;
    /**
     * The visitor sees the normal success, but nothing is stored or sent.
     */
    case Spam;
    case RateLimited;
}
