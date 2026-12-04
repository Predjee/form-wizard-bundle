<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\FieldType;

use Yiggle\FormWizardBundle\Form\Domain\FieldType\AsWizardFieldType as MovedAttribute;

/*
 * Keeps host code that uses the 0.5 name working until 2.0. Autoloaded only when the old name is used; the bundle's
 * service loading excludes this file.
 */
trigger_deprecation('yiggle/form-wizard-bundle', '1.0', 'The "%s" class is deprecated, use "%s" instead; it will be removed in 2.0.', 'Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType', MovedAttribute::class);

class_alias(MovedAttribute::class, 'Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType');
