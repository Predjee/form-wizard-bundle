<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Yiggle\FormWizardBundle\Commerce\UserInterface\OrderSummary\PriceChangeWatch;

/**
 * `form_wizard_order_notices(wizard, receipt)`: the messages the order summary shows above its lines.
 *
 * @internal
 */
final class OrderSummaryExtension extends AbstractExtension
{
    public function __construct(
        private readonly PriceChangeWatch $priceChanges,
    ) {
    }

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('form_wizard_order_notices', $this->priceChanges->notices(...)),
        ];
    }
}
