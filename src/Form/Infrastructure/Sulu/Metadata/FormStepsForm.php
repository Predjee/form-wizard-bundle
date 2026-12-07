<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Metadata;

use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormInterface;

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
