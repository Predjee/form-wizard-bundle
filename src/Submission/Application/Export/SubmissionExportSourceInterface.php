<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Export;

use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Streams the submissions of one form that match an export filter, oldest first, in batches. A batch is released
 * once the next one is asked for, so memory stays flat however many submissions the form has.
 *
 * @internal
 */
interface SubmissionExportSourceInterface
{
    /**
     * @return iterable<list<WizardSubmissionInterface>> non-empty batches
     */
    public function batchesForExport(string $formUuid, SubmissionExportFilter $filter): iterable;
}
