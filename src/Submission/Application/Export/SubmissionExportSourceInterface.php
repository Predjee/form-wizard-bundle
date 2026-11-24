<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Export;

use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;

/**
 * Streams the submissions of one form that match an export filter.
 */
interface SubmissionExportSourceInterface
{
    /**
     * @return iterable<WizardSubmission>
     */
    public function iterateForExport(string $formUuid, SubmissionExportFilter $filter): iterable;
}
