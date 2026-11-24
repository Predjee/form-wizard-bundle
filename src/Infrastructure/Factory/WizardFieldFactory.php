<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Factory;

use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardFieldFactoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFieldInterface;

/**
 * @internal Doctrine factory used internally for entity creation.
 */
final class WizardFieldFactory implements WizardFieldFactoryInterface
{
    public function create(?string $uuid = null): WizardFieldInterface
    {
        return new WizardField($uuid);
    }
}
