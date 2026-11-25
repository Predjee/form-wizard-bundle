<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Adds columns to the submissions list in the admin, so other contexts can show their state there.
 *
 * @api
 */
#[AutoconfigureTag(self::TAG)]
interface SubmissionListColumnInterface
{
    public const string TAG = 'yiggle_form_wizard.submission_list_column';

    /**
     * Gets one page at a time, so an implementation can load what it needs in one query.
     *
     * @param list<WizardSubmissionInterface> $submissions
     * @return array<string, array<string, scalar|null>> list fields by name, per submission uuid
     */
    public function columns(array $submissions, string $locale): array;
}
