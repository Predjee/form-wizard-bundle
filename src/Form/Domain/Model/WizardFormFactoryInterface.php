<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Model;

/**
 * Creates instances of the configured form model (`yiggle_form_wizard.objects.form.model`).
 *
 * @api
 */
interface WizardFormFactoryInterface
{
    public function createNew(): WizardFormInterface;
}
