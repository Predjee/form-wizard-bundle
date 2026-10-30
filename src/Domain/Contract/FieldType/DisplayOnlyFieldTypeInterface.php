<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Contract\FieldType;

/**
 * Marks field types that only show something, such as text or an image: they take no input and leave no data
 * in submissions, mails or exports.
 */
interface DisplayOnlyFieldTypeInterface
{
}
