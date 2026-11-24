<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Message;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardFlowData;

/**
 * Completes a finished wizard. Handled synchronously; the handler returns a
 * {@see \Yiggle\FormWizardBundle\Submission\Application\Completion\CompleteWizardResult}.
 *
 * @internal
 */
final readonly class CompleteWizard
{
    public function __construct(
        public WizardFormInterface $wizard,
        public WizardFlowData $data,
        public string $currency = 'EUR',
        public ?string $returnUrl = null,
    ) {
    }
}
