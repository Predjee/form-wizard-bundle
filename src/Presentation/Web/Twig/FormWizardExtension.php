<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Presentation\Web\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Yiggle\FormWizardBundle\Application\Service\CommerceFeature;

/**
 * `{{ form_wizard('<uuid>') }}`, and `form_wizard_commerce_enabled()` for templates that show prices or receipts.
 *
 * @internal
 */
final class FormWizardExtension extends AbstractExtension
{
    public function __construct(
        private readonly CommerceFeature $commerce,
    ) {
    }

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('form_wizard', [FormWizardRenderer::class, 'render'], [
                'is_safe' => ['html'],
            ]),
            new TwigFunction('form_wizard_commerce_enabled', $this->commerce->isEnabled(...)),
        ];
    }
}
