<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Completion;

enum CompletionOutcomeType
{
    case Completed;
    case Redirect;
    case Held;
    case OptionFull;
    case Unavailable;
}
