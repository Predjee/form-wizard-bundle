<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Export;

use Yiggle\Hive\Form\Domain\Condition\ConditionRule;

/**
 * A filter on a field inside a repeatable group ($group set) keeps only the matching rows of that group; its rule
 * refers to the row through ConditionFieldReference::CURRENT_ROW.
 *
 * @internal
 */
final readonly class ExportFieldFilter
{
    public function __construct(
        public string $stepUuid,
        public ConditionRule $rule,
        public ?string $group = null,
    ) {
    }

    public function isRowFilter(): bool
    {
        return $this->group !== null;
    }
}
