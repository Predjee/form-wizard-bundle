<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * Keeps a form that was moved to the trash restorable until the trash item is removed (ADR 004 §3).
 *
 * @internal
 */
interface FormTrashInterface
{
    public function store(WizardFormInterface $form): void;
}
