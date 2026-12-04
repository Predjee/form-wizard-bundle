<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Application\Money;

/**
 * Amounts as text for the admin, in the editor's locale; the admin never formats numbers itself (ADR 020).
 *
 * @internal
 */
final readonly class MoneyFormatter
{
    public function format(int $cents, string $currency, string $locale): string
    {
        $formatter = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);

        return (string) $formatter->formatCurrency($cents / 100, $currency);
    }
}
