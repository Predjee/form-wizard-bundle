<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Completion;

/**
 * @internal
 */
enum HeldResultType
{
    case NotFound;
    case Forbidden;
    case Redirect;
    case Show;

    /**
     * A retried payment found the places taken; the visitor is not sent to pay.
     */
    case SoldOut;
}
