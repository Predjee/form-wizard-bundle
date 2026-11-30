<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;

/**
 * Deletes a step field the editor removed. Step fields are not orphan-removed because the builder may move them
 * to another step, which orphan removal would turn into a delete (FW-905).
 *
 * @internal
 */
interface StepFieldRemoverInterface
{
    public function remove(WizardStepField $stepField): void;
}
