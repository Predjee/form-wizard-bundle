<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Export;

use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Streams the submissions of one form that match an export filter.
 *
 * @internal
 */
interface SubmissionExportSourceInterface
{
    /**
     * @return iterable<WizardSubmissionInterface>
     */
    public function iterateForExport(string $formUuid, SubmissionExportFilter $filter): iterable;
}
