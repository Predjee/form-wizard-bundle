<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\FieldType;

interface AdminComplexityAwareInterface
{
    public function isAllowedInsideRepeatableGroup(): bool;
}
