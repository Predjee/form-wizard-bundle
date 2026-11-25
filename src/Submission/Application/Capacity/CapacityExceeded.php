<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Capacity;

/**
 * The form closed, or its last places (or those of a chosen option) were taken while the visitor filled it in.
 *
 * @internal
 */
final class CapacityExceeded extends \RuntimeException
{
    public function __construct(
        public readonly string $reason,
    ) {
        parent::__construct(\sprintf('The form is not available: %s.', $reason));
    }
}
