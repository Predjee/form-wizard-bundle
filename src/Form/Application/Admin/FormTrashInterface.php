<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * Keeps a form that was moved to the trash restorable until the trash item is removed.
 *
 * @internal
 */
interface FormTrashInterface
{
    public function store(FormInterface $form): void;
}
