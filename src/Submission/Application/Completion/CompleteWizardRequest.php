<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Completion;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardFlowData;

/**
 * @internal
 */
final readonly class CompleteWizardRequest
{
    public function __construct(
        public WizardFormInterface $wizard,
        public WizardFlowData $data,
        public string $currency = 'EUR',
    ) {
    }
}
