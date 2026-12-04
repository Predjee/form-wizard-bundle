<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\VatNumber;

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
        $locale = $this->translator->getLocale();
        $values = array_map(static fn (string $country): array => [
            'name' => $country,
            'title' => \Locale::getDisplayRegion('-' . $country, $locale),
        ], VatNumber::countries());
        $collator = new \Collator($locale);
        usort($values, static fn (array $a, array $b): int => (int) $collator->compare($a['title'], $b['title']));

        return $values;
    }
}
