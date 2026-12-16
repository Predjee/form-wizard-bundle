<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

use Yiggle\Hive\Form\Domain\Model\StepField;

/**
 * Not orphan-removed: the builder may move a step field to another step, which orphan removal would turn into a delete.
 *
 * @internal
 */
interface StepFieldRemoverInterface
{
    public function remove(StepField $stepField): void;
}
