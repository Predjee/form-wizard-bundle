<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Model;

/**
 * Creates instances of the configured form model (`yiggle_hive.objects.form.model`).
 *
 * @api
 * @use-only
 */
interface WizardFormFactoryInterface
{
    public function createNew(): WizardFormInterface;
}
