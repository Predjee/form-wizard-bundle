<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\FormMount;

/**
 * @internal A wizard selected on a page, and the block or property path it sits in.
 */
final readonly class FormMount
{
    public function __construct(
        public string $key,
        public string $wizardUuid,
    ) {
    }
}
