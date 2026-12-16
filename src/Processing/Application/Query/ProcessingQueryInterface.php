<?php

declare(strict_types=1);

namespace Yiggle\Hive\Processing\Application\Query;

use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal
 */
interface ProcessingQueryInterface
{
    /**
     * Not done: never logged (still queued or failed), or claimed before the date and never sent (the worker died).
     *
     * @param non-empty-list<string> $mailTypes
     * @return list<SubmissionInterface>
     */
    public function findUnconfirmed(array $mailTypes, \DateTimeImmutable $before, int $limit): array;

    /**
     * @param non-empty-list<string> $mailTypes
     */
    public function countUnconfirmed(array $mailTypes, \DateTimeImmutable $before): int;

    /**
     * @return array<string, int> submissions created since the date, per submission status value
     */
    public function countsByStatusSince(\DateTimeImmutable $since): array;

    /**
     * @return array<string, int> mails sent since the date, per mail type
     */
    public function sentMailCountsSince(\DateTimeImmutable $since): array;
}
