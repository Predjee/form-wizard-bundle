<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Contract\Factory;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFieldInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepFieldInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepInterface;

interface WizardStepFieldFactoryInterface
{
    public function create(
        WizardStepInterface $step,
        WizardFieldInterface $field,
        ?string $uuid = null
    ): WizardStepFieldInterface;
}
