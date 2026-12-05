<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Kind;

/**
 * The bundle's own kind: every field type, no required steps, listed under *Forms*.
 *
 * @internal
 */
#[AsFormKind(self::KEY)]
final readonly class DefaultFormKind implements FormKindInterface
{
    public const string KEY = 'form';

    #[\Override]
    public function label(): string
    {
        return 'yiggle_form_wizard.form.kind.form';
    }

    #[\Override]
    public function fieldTypes(): ?array
    {
        return null;
    }

    #[\Override]
    public function requiredSteps(): array
    {
        return [];
    }

    #[\Override]
    public function navigation(): ?FormKindNavigation
    {
        return null;
    }
}
