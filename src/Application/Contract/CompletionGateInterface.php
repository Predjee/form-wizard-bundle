<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Contract;

use Yiggle\FormWizardBundle\Application\Data\CompletionStatus;
use Yiggle\FormWizardBundle\Application\Exception\CompletionStartFailed;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;

/**
 * Decides whether a new submission completes directly or is held until something else happens, such as a payment.
 */
interface CompletionGateInterface
{
    /**
     * Called before the submission is stored. A held submission keeps its place but does not complete yet.
     */
    public function holds(WizardFormInterface $wizard, WizardSubmissionInterface $submission): bool;

    /**
     * Called after a held submission is stored. Starts what it waits for and returns the URL to send the
     * visitor to, or null to show the regular finish page. Also called when the visitor retries a held
     * submission whose status is retryable.
     *
     * @throws CompletionStartFailed
     */
    public function start(WizardFormInterface $wizard, WizardSubmissionInterface $submission): ?string;

    /**
     * Refreshes and returns the state of a held submission.
     */
    public function status(WizardSubmissionInterface $submission): CompletionStatus;
}
