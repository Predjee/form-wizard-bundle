<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Flow;

use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal
 */
interface WizardSubmissionCreatorInterface
{
    /**
     * `held` is true when the completion gate holds the submission (see CompletionGateInterface).
     * `$returnUrl` is the already validated page the visitor returns to after an external step, such as a payment.
     *
     * @return array{
     *     submission: WizardSubmissionInterface,
     *     held: bool
     * }
     */
    public function create(
        WizardFormInterface $wizard,
        WizardFlowData $data,
        string $currency,
        ?string $returnUrl = null,
    ): array;
}
