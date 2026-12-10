<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Export;

use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Streams the submissions of one form that match an export filter, oldest first, in batches. A batch is released
 * once the next one is asked for, so memory stays flat however many submissions the form has.
 *
 * @internal
 */
interface SubmissionExportSourceInterface
{
    /**
     * @return iterable<list<SubmissionInterface>> non-empty batches
     */
    public function batchesForExport(string $formUuid, SubmissionExportFilter $filter): iterable;

    /**
     * The definitions the matching submissions were answered against, newest first.
     *
     * @return list<FormDefinition>
     */
    public function definitionsForExport(string $formUuid, SubmissionExportFilter $filter): array;
}
