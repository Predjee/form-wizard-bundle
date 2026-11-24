<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Contract;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;

/**
 * Rewrites the visible answers before a submission is stored and priced, for example to replace a typed
 * discount code by the discount it gave.
 */
#[AutoconfigureTag(self::TAG)]
interface SubmittedDataProcessorInterface
{
    public const string TAG = 'yiggle_form_wizard.submitted_data_processor';

    /**
     * @param array<string, array<string, mixed>> $submittedData answers per step uuid
     * @return array<string, array<string, mixed>>
     */
    public function process(WizardFormInterface $form, array $submittedData): array;
}
