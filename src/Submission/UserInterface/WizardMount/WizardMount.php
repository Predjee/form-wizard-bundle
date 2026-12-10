<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\WizardMount;

/**
 * @internal A wizard selected on a page, and the block or property path it sits in.
 */
final readonly class WizardMount
{
    public function __construct(
        public string $key,
        public string $wizardUuid,
    ) {
    }
}
