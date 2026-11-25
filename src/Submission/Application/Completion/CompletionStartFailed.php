<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Completion;

/**
 * A completion gate could not start the step that holds a stored submission.
 *
 * @internal
 */
final class CompletionStartFailed extends \RuntimeException
{
    public function __construct(
        public readonly string $submissionUuid,
        ?\Throwable $previous = null,
    ) {
        parent::__construct('Starting the held completion failed.', 0, $previous);
    }
}
