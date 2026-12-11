<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal
 */
final readonly class SubmissionListColumns
{
    /**
     * @param iterable<SubmissionListColumnInterface> $columns
     */
    public function __construct(
        private SubmissionRowLabel $rowLabel,
        #[AutowireIterator(SubmissionListColumnInterface::TAG)]
        private iterable $columns = [],
    ) {
    }

    /**
     * Every column of a page, with the row's title and summary worked out from them.
     *
     * @param list<SubmissionInterface> $submissions
     * @return array<string, array<string, scalar|null>> per submission uuid
     */
    public function for(array $submissions, string $locale): array
    {
        $fields = [];
        foreach ($this->columns as $column) {
            foreach ($column->columns($submissions, $locale) as $uuid => $columns) {
                $fields[$uuid] = [...$fields[$uuid] ?? [], ...$columns];
            }
        }
        foreach ($submissions as $submission) {
            $uuid = $submission->getUuid();
            $fields[$uuid] = [...$fields[$uuid] ?? [], ...$this->rowLabel->label($submission, $fields[$uuid] ?? [], $locale)];
        }

        return $fields;
    }
}
