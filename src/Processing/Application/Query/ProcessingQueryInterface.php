<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Application\Query;

use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Read model of the processing dashboard: submissions and the mails sent for them.
 *
 * @internal
 */
interface ProcessingQueryInterface
{
    /**
     * Finished submissions created before the date with a mail of one of the given types that is not done: never
     * logged (still queued or failed), or claimed before the date and never sent (the worker died). Oldest first.
     *
     * @param non-empty-list<string> $mailTypes
     * @return list<WizardSubmissionInterface>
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
