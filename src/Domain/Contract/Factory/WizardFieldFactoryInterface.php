<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Contract\Factory;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFieldInterface;

interface WizardFieldFactoryInterface
{
    public function create(?string $uuid = null): WizardFieldInterface;
}
