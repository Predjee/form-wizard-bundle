<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata;

use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormInterface;

/**
 * Title only; the other settings follow once the form exists (ADR 015).
 *
 * @internal
 */
final readonly class FormAddForm implements AdminFormInterface
{
    #[\Override]
    public static function key(): string
    {
        return FormAdminKeys::FORM_ADD;
    }

    #[\Override]
    public function build(AdminFormBuilder $form): void
    {
        $section = $form->section('general')
            ->title('yiggle_form_wizard.form.settings.add.title')
            ->help('yiggle_form_wizard.form.settings.add.info');
        $section->text('title', 'yiggle_form_wizard.form.title')->colspan(8)->required();
    }
}
