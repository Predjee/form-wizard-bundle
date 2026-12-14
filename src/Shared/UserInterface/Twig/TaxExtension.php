<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\UserInterface\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Yiggle\Hive\Shared\Application\Tax\TaxRowLabels;

/**
 * `{{ hive_tax_label(row, locale) }}` names a row of a tax breakdown, `{{ hive_tax_included(row, currency, locale) }}`
 * is a consumer's line under the total; the locale defaults to the request's.
 *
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
