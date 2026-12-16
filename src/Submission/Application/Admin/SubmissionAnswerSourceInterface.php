<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

/**
 * Without loading the submissions themselves.
 *
 * @internal
 */
interface SubmissionAnswerSourceInterface
{
    /**
     * Keyed by step uuid, then by field name.
     *
     * @return iterable<int, array<string, mixed>>
     */
    public function iterateAnswersByFormUuid(string $formUuid): iterable;
}
