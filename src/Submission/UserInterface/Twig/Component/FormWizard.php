<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * `<twig:FormWizard id="<uuid>" />`; registered only when symfony/ux-twig-component is installed.
 *
 * @internal
 */
#[AsTwigComponent('FormWizard', template: '@YiggleFormWizard/submission/wizard/FormWizard.html.twig')]
final class FormWizard
{
    public string $id = '';
}
