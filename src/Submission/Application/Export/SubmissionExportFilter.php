<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Export;

use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;

/**
 * Which submissions (and which repeatable group rows) an export contains.
 * Period, status and total are applied in the query; answer filters per submission.
 */
final readonly class SubmissionExportFilter
{
    /**
     * @param list<SubmissionStatus> $statuses empty means every status
     * @param list<ExportFieldFilter> $fields all must match
     */
    public function __construct(
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $until = null,
        public array $statuses = [],
        public ?int $minTotalCents = null,
        public ?int $maxTotalCents = null,
        public array $fields = [],
    ) {
    }
}
