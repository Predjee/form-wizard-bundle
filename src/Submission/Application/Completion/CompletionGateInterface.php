<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Completion;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Decides whether a new submission completes directly or is held until something else happens, such as a payment.
 *
 * @api
 */
interface CompletionGateInterface
{
    /**
     * Called before the submission is stored. A held submission keeps its place but does not complete yet.
     */
    public function holds(FormInterface $wizard, SubmissionInterface $submission): bool;

    /**
     * Called after a held submission is stored. Starts what it waits for and returns the URL to send the
     * visitor to, or null to show the regular finish page. Also called when the visitor retries a held
     * submission whose status is retryable.
     *
     * @throws CompletionStartFailed
     */
    public function start(FormInterface $wizard, SubmissionInterface $submission): ?string;

    /**
     * Refreshes and returns the state of a held submission.
     */
    public function status(SubmissionInterface $submission): CompletionStatus;
}
