<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Adds columns to the forms list in the admin, so other contexts can show their figures there.
 *
 * @api
 */
#[AutoconfigureTag(self::TAG)]
interface WizardFormListColumnInterface
{
    public const string TAG = 'yiggle_form_wizard.form_list_column';

    /**
     * @return array<string, scalar|null> list fields by name, as declared in the `fw_forms` list metadata
     */
    public function columns(WizardFormInterface $form): array;
}
