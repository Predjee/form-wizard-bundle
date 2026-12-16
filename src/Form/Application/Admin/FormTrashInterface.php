<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * @internal
 */
interface FormTrashInterface
{
    public function store(FormInterface $form): void;
}
