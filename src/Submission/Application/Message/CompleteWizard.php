<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Message;

use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Submission\Application\Flow\WizardFlowData;

/**
 * Completes a finished wizard. Handled synchronously; the handler returns a
 * {@see \Yiggle\Hive\Submission\Application\Completion\CompleteWizardResult}.
 *
 * @api class name is stable so routing can exclude it: it must stay synchronous (`framework.messenger.routing`); constructing or dispatching it is internal
 */
final readonly class CompleteWizard
{
    /**
     * @internal
     */
    public function __construct(
        public WizardFormInterface $wizard,
        public WizardFlowData $data,
        public string $currency = 'EUR',
        public ?string $returnUrl = null,
    ) {
    }
}
