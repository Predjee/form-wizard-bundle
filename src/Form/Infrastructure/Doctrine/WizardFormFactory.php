<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Doctrine;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Form\Domain\Model\BaseWizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormFactoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * @internal
 */
final readonly class WizardFormFactory implements WizardFormFactoryInterface
{
    /**
     * @param class-string<BaseWizardForm> $modelClass
     */
    public function __construct(
        #[Autowire(param: 'yiggle_form_wizard.model.form.class')]
        private string $modelClass,
    ) {
    }

    #[\Override]
    public function createNew(): WizardFormInterface
    {
        return new ($this->modelClass)();
    }
}
