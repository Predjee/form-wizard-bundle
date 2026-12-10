<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Yiggle\Hive\Form\Application\Commerce\CommerceFeature;
use Yiggle\Hive\Form\Application\Locale\FormLocale;

/**
 * `{{ hive_form('<uuid>') }}`, plus `hive_commerce_enabled()` , `hive_shows_receipt(wizard)` and `hive_form_locale(wizard)` for templates that show prices or receipts.
 *
 * @internal
 */
final class HiveFormExtension extends AbstractExtension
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
            new TwigFunction('hive_form', [HiveFormRenderer::class, 'render'], [
                'is_safe' => ['html'],
            ]),
            new TwigFunction('hive_commerce_enabled', $this->commerce->isEnabled(...)),
            new TwigFunction('hive_shows_receipt', $this->commerce->showsReceipt(...)),
            new TwigFunction('hive_form_locale', $this->locale->of(...)),
        ];
    }
}
