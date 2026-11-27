<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Validation;

/**
 * Thrown when an admin submits a wizard definition that cannot be stored.
 *
 * Throw it from a `WizardFormAdminSectionInterface::write()` to answer with a readable 422.
 *
 * @api
 */
final class InvalidWizardDefinition extends \InvalidArgumentException
{
}
