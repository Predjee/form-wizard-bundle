<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Completion;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Decides whether a new submission completes at once or is held until something else happens, such as a payment.
 *
 * @api
 */
interface CompletionGateInterface
{
    /**
     * Called before the submission is stored. A held submission keeps its place but does not complete yet.
     */
    public function holds(FormInterface $form, SubmissionInterface $submission): bool;

    /**
     * Called after a held submission is stored, and again when the visitor retries one whose status is retryable.
     * Returns the URL to send the visitor to, or null for the regular finish page.
     *
     * @throws CompletionStartFailed
     */
    public function start(FormInterface $form, SubmissionInterface $submission): ?string;

    public function status(SubmissionInterface $submission): CompletionStatus;
}
