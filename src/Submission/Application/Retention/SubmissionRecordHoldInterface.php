<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Retention;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * For example while the law requires keeping its invoice.
 *
 * @api
 */
#[AutoconfigureTag(self::TAG)]
interface SubmissionRecordHoldInterface
{
    public const string TAG = 'yiggle_hive.submission_record_hold';

    public function holds(SubmissionInterface $submission): bool;
}
