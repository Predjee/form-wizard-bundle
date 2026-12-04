<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\Locale\FormLocale;

/**
 * `{{ form_wizard('<uuid>') }}`, plus `form_wizard_commerce_enabled()` , `form_wizard_shows_receipt(wizard)` and `form_wizard_locale(wizard)` for templates that show prices or receipts.
 *
 * @internal
 */
final class FormWizardExtension extends AbstractExtension
{
    public function __construct(
        private readonly CommerceFeature $commerce,
        private readonly FormLocale $locale,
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
            new TwigFunction('form_wizard_shows_receipt', $this->commerce->showsReceipt(...)),
            new TwigFunction('form_wizard_locale', $this->locale->of(...)),
        ];
    }
}
