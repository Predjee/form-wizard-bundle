<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Export;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Adds columns to the submission export, after the fixed columns and before the answers.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface SubmissionExportColumnsInterface
{
    public const string TAG = 'yiggle_hive.submission_export_columns';

    /**
     * @return list<string> translated column headers, empty when the form has none of these columns
     */
    public function headers(FormInterface $form): array;

    /**
     * Cells for one export batch at a time, so a column can look up what it needs once per batch.
     *
     * @param list<SubmissionInterface> $submissions
     *
     * @return array<string, array<string, string>> per submission uuid, a cell per header returned by headers()
     */
    public function cells(FormInterface $form, array $submissions): array;
}
