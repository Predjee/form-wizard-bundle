<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Validation;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Adds configuration problems of another context (for example the payment setup) to WizardDefinitionValidator.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface WizardDefinitionCheckInterface
{
    public const string TAG = 'yiggle_form_wizard.definition_check';

    /**
     * @param bool $hasPrices whether any field of the form can add to the price
     * @return list<string>
     */
    public function problems(WizardFormInterface $form, bool $hasPrices): array;
}
