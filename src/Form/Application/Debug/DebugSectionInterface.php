<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Debug;

use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Adds a section of another context (for example the payment providers) to `debug:form-wizard`.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface DebugSectionInterface
{
    public const string TAG = 'yiggle_form_wizard.debug_section';

    public function render(SymfonyStyle $io): void;
}
