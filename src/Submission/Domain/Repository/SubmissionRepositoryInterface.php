<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Repository;

use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Application-level abstraction over submission persistence.
 *
 * This prevents Application services from depending directly on Doctrine.
 *
 * @api
 * @use-only
 */
interface SubmissionRepositoryInterface
{
    public function save(SubmissionInterface $submission): void;

    /**
     * Registers the removal without flushing; the caller flushes. The uploaded files are deleted after
     * that flush.
     */
    public function remove(SubmissionInterface $submission): void;

    public function findByUuid(string $uuid): ?SubmissionInterface;

    /**
     * @return iterable<int, SubmissionInterface>
     */
    public function iterateByFormUuid(string $formUuid): iterable;
}
