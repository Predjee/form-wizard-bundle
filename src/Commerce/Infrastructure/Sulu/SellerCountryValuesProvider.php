<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Sulu;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Commerce\Domain\Shop\VatNumber;

/**
 * The EU member states a seller can be based in, by name in the admin's language and in alphabetical order.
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
        return CountryChoices::byName(VatNumber::countries(), $this->translator->getLocale());
    }
}
