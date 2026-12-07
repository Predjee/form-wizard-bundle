<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal
 */
final readonly class SubmissionListColumns
{
    /**
     * @param iterable<SubmissionListColumnInterface> $columns
     */
    public function __construct(
        #[AutowireIterator(SubmissionListColumnInterface::TAG)]
        private iterable $columns = [],
    ) {
    }

    /**
     * @param list<WizardSubmissionInterface> $submissions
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

        return $fields;
    }
}
