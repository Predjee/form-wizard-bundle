<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\FieldType;

/**
 * @api
 */
interface AdminComplexityAwareInterface
{
    public function isAllowedInsideRepeatableGroup(): bool;
}
