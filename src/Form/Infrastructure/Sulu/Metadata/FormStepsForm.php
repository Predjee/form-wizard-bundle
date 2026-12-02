<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata;

use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormInterface;

/**
 * Empty on purpose: WizardFieldMetadataVisitor adds the steps editor to it.
 *
 * @internal
 */
final readonly class FormStepsForm implements AdminFormInterface
{
    #[\Override]
    public static function key(): string
    {
        return FormAdminKeys::FORM_STEPS;
    }

    #[\Override]
    public function build(AdminFormBuilder $form): void
    {
    }
}
