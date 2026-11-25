<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Export;

use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionRule;

/**
 * One answer filter of an export. A filter on a field inside a repeatable group ($group set) keeps only
 * the rows of that group that match; its rule then refers to the row through ConditionFieldReference::CURRENT_ROW.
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
