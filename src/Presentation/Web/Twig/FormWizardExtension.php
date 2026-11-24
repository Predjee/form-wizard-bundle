<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Presentation\Web\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `{{ form_wizard('<uuid>') }}`
 *
 * @internal
 */
final class FormWizardExtension extends AbstractExtension
{
    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('form_wizard', [FormWizardRenderer::class, 'render'], [
                'is_safe' => ['html'],
            ]),
        ];
    }
}
