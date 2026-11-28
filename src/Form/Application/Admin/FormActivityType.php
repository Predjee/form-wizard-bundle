<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

/**
 * @internal
 */
enum FormActivityType: string
{
    case Created = 'created';
    case Modified = 'modified';
    case Removed = 'removed';
    case Restored = 'restored';
}
