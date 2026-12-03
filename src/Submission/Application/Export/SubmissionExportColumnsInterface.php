<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Export;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Adds columns to the submission export, after the fixed columns and before the answers.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface SubmissionExportColumnsInterface
{
    public const string TAG = 'yiggle_form_wizard.submission_export_columns';

    /**
     * @return list<string> translated column headers, empty when the form has none of these columns
     */
    public function headers(WizardFormInterface $form): array;

    /**
     * Cells for one export batch at a time, so a column can look up what it needs once per batch.
     *
     * @param list<WizardSubmissionInterface> $submissions
     *
     * @return array<string, array<string, string>> per submission uuid, a cell per header returned by headers()
     */
    public function cells(WizardFormInterface $form, array $submissions): array;
}
