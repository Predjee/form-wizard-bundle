<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Flow;

/**
 * Whether a finished form may be completed, as the submit gate sees it.
 *
 * @internal
 */
enum SubmitVerdict
{
    case Accepted;
    case CaptchaFailed;
    /**
     * Looks like spam: the visitor sees the normal success, but nothing is stored or sent.
     */
    case Spam;
    case RateLimited;
}
