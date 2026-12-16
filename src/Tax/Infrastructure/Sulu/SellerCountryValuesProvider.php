<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Infrastructure\Sulu;

use Symfony\Component\Intl\Countries;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal
 */
final readonly class SellerCountryValuesProvider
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
        return CountryChoices::byName(array_values(Countries::getCountryCodes()), $this->translator->getLocale());
    }
}
