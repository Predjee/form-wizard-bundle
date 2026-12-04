<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

/**
 * @internal
 */
enum NoticeTone: string
{
    case Info = 'info';
    case Pending = 'pending';
    case Problem = 'problem';
}
