<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\UserInterface\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Yiggle\Hive\Shared\Application\Tax\TaxRowLabels;

/**
 * @internal
 */
final class TaxExtension extends AbstractExtension
{
    public function __construct(
        private readonly TaxRowLabels $labels,
    ) {
    }

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('hive_tax_label', $this->labels->label(...)),
            new TwigFunction('hive_tax_included', $this->labels->included(...)),
        ];
    }
}
