<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

/**
 * Records admin changes to forms; the entries are written after the admin request is flushed (ADR 004).
 *
 * @internal
 */
interface FormActivityLogInterface
{
    public function record(FormActivity $activity): void;
}
