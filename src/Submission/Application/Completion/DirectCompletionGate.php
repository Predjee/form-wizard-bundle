<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Completion;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Core default: every submission completes directly.
 *
 * @internal
 */
final readonly class DirectCompletionGate implements CompletionGateInterface
{
    public function holds(FormInterface $wizard, SubmissionInterface $submission): bool
    {
        return false;
    }

    public function start(FormInterface $wizard, SubmissionInterface $submission): ?string
    {
        throw new \LogicException('DirectCompletionGate never holds a submission.');
    }

    /**
     * Only reached for a submission held before the holding module was switched off; nothing resolves it here.
     */
    public function status(SubmissionInterface $submission): CompletionStatus
    {
        return CompletionStatus::Pending;
    }
}
