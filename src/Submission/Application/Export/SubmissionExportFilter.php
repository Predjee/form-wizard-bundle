<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Export;

use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;

/**
 * Which submissions (and which repeatable group rows) an export contains.
 * Period, status and total are applied in the query; answer filters per submission.
 *
 * @internal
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

    /**
     * Applies the answer filters. Returns false when the submission does not match, null when every
     * repeatable group row may stay, or the row indexes that match every row filter.
     *
     * @param array<string, mixed> $data visible answers per step
     * @return list<int>|false|null
     */
    public function matchingRows(ConditionEvaluatorInterface $evaluator, array $data): array|false|null
    {
        $allowed = null;
        foreach ($this->fields as $field) {
            $set = new ConditionSet('all', [$field->rule]);

            if (! $field->isRowFilter()) {
                /** @var array<string, array<string, mixed>> $data */
                if (! $evaluator->isSatisfied($set, $data)) {
                    return false;
                }
                continue;
            }

            $rows = $data[$field->stepUuid][$field->group] ?? [];
            $matching = [];
            foreach (\is_array($rows) ? array_values($rows) : [] as $index => $row) {
                /** @var array<string, array<string, mixed>> $context */
                $context = [
                    ...$data,
                    ConditionFieldReference::CURRENT_ROW => \is_array($row) ? $row : [],
                ];
                if ($evaluator->isSatisfied($set, $context)) {
                    $matching[] = $index;
                }
            }

            $allowed = $allowed === null ? $matching : array_values(array_intersect($allowed, $matching));
            if ($allowed === []) {
                return false;
            }
        }

        return $allowed;
    }
}
