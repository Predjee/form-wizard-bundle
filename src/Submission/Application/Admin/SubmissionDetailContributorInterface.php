<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface SubmissionDetailContributorInterface
{
    public const string TAG = 'yiggle_hive.submission_detail_contributor';

    /**
     * @return list<SubmissionDetailSection> placed in the pane by their type, after the core sections of that type
     */
    public function sections(SubmissionInterface $submission, string $locale): array;

    /**
     * Any other route is refused when the detail is built.
     *
     * @return list<string>
     */
    public function actionRoutes(): array;

    /**
     * @return list<array{string, \DateTimeImmutable}> events as [label key, moment]; the admin translates
     *         `yiggle_hive.submission.timeline.<key>`
     */
    public function timeline(SubmissionInterface $submission): array;
}
