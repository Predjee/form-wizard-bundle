<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Privacy;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Adds data that another context stores for a submission (for example its payments) to the personal-data
 * command, so the submission itself does not need to know it.
 *
 * @api
 */
#[AutoconfigureTag(self::TAG)]
interface PersonalDataSectionInterface
{
    public const string TAG = 'yiggle_form_wizard.personal_data_section';

    /**
     * Key of the section in the JSON export.
     */
    public function key(): string;

    /**
     * Column header in the overview table.
     */
    public function label(): string;

    /**
     * One-line value for the overview table.
     */
    public function summarize(WizardSubmissionInterface $submission): string;

    /**
     * @return array<mixed> the section in the JSON export
     */
    public function export(WizardSubmissionInterface $submission): array;
}
