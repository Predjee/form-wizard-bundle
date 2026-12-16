<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Privacy;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * So the submission itself does not need to know it.
 *
 * @api
 */
#[AutoconfigureTag(self::TAG)]
interface PersonalDataSectionInterface
{
    public const string TAG = 'yiggle_hive.personal_data_section';

    /**
     * The section's key in the JSON export.
     */
    public function key(): string;

    /**
     * The column header in the overview table.
     */
    public function label(): string;

    /**
     * A one-line value for the overview table.
     */
    public function summarize(SubmissionInterface $submission): string;

    /**
     * @return array<mixed> the section in the JSON export
     */
    public function export(SubmissionInterface $submission): array;
}
