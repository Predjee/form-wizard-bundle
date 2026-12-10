<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Infrastructure\Sulu;

use Symfony\Component\Intl\Countries;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Every country a seller can be based in, by name in the admin's language and in alphabetical order.
 *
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
