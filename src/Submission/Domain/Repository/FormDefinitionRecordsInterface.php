<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Repository;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\FormDefinitionRecord;

/**
 * @internal
 */
interface FormDefinitionRecordsInterface
{
    /**
     * The stored definition of the form as it is now, stored first when this content is new.
     */
    public function current(FormInterface $form): FormDefinitionRecord;
}
