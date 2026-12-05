<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Capacity;

/**
 * The form closed, or its last places (or those of a chosen option) were taken while the visitor filled it in.
 * `stepUuid` names the step of a chosen option that is full.
 *
 * @internal
 */
final class CapacityExceeded extends \RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly ?string $stepUuid = null,
    ) {
        parent::__construct(\sprintf('The form is not available: %s.', $reason));
    }
}
