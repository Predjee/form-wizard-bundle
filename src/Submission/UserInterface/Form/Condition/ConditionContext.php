<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Form\Condition;

/**
 * @internal Visible answers of the current step form, shared with nested repeatable rows.
 */
final class ConditionContext
{
    /**
     * @param array<string, array<string, mixed>> $answers
     */
    public function __construct(
        public array $answers = [],
    ) {
    }
}
