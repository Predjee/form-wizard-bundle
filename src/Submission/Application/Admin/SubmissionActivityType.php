<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

/**
 * @internal
 */
enum SubmissionActivityType
{
    case Modified;
    case Removed;
}
