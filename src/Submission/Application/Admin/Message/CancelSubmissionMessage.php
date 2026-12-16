<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin\Message;

/**
 * The handler returns the submission.
 *
 * @internal
 */
final readonly class CancelSubmissionMessage
{
    /**
     * @param bool $releasePlaces gives the places of a completed registration to someone else
     */
    public function __construct(
        public string $uuid,
        public bool $releasePlaces,
    ) {
    }
}
