<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin\Message;

/**
 * Its uploaded files go after the flush.
 *
 * @internal
 */
final readonly class RemoveSubmissionMessage
{
    public function __construct(
        public string $uuid,
    ) {
    }
}
