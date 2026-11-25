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
     * Finished submissions whose mail of the given type was never logged: still queued, failed or lost. Oldest first.
     *
     * @return list<WizardSubmissionInterface>
     */
    public function findUnconfirmed(string $mailType, \DateTimeImmutable $createdBefore, int $limit): array;

    public function countUnconfirmed(string $mailType, \DateTimeImmutable $createdBefore): int;

    /**
     * @return array<string, int> submissions created since the date, per submission status value
     */
    public function countsByStatusSince(\DateTimeImmutable $since): array;

    /**
     * @return array<string, int> mails sent since the date, per mail type
     */
    public function sentMailCountsSince(\DateTimeImmutable $since): array;
}
