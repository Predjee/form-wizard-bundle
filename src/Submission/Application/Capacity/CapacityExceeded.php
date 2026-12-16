<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Capacity;

/**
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
