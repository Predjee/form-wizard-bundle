<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Infrastructure\Sulu;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Tax\Domain\Model\NonEuVatCountry;

/**
 * The countries outside the EU where a seller can say they are registered for VAT.
 *
 * @internal
 */
final readonly class NonEuVatCountryValuesProvider
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return list<array{name: string, title: string}>
     */
    public function getValues(): array
    {
        return CountryChoices::byName(NonEuVatCountry::codes(), $this->translator->getLocale());
    }
}
