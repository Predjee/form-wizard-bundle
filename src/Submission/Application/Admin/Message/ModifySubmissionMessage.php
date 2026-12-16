<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin\Message;

/**
 * A null flag keeps the stored one. The handler returns the submission.
 *
 * @internal
 */
final readonly class ModifySubmissionMessage
{
    public function __construct(
        public string $uuid,
        public ?bool $handled,
        public ?string $internalNote,
    ) {
    }
}
