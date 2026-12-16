<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Completion;

/**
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
