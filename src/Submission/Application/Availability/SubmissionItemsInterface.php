<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Availability;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Such as the lines of its order.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface SubmissionItemsInterface
{
    public const string TAG = 'yiggle_hive.submission_items';

    /**
     * @return array<string, positive-int>
     */
    public function items(SubmissionInterface $submission): array;
}
