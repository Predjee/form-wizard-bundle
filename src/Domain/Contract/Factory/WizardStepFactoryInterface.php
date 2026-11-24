<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Contract\Factory;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepInterface;

interface WizardStepFactoryInterface
{
    public function create(?string $uuid = null): WizardStepInterface;
}
