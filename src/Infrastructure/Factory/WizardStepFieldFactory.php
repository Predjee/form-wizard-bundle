<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Factory;

use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardStepFieldFactoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFieldInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepFieldInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepInterface;

/**
 * @internal Internal factory for step field entities.
 */
final class WizardStepFieldFactory implements WizardStepFieldFactoryInterface
{
    public function create(
        WizardStepInterface $step,
        WizardFieldInterface $field,
        ?string $uuid = null
    ): WizardStepFieldInterface {
        return new WizardStepField($step, $field, $uuid);
    }
}
