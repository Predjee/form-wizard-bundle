<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * @internal "Draft" or "Online" in the forms list, from `published`.
 */
final readonly class FormStatusListColumn implements WizardFormListColumnInterface
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function columns(WizardFormInterface $form): array
    {
        return [
            'status' => $this->translator->trans(
                $form->isPublished() ? 'yiggle_form_wizard.form.status_online' : 'yiggle_form_wizard.form.status_draft',
                domain: 'admin',
            ),
        ];
    }
}
