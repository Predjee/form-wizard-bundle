<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Sulu;

/**
 * Countries as admin choices: by name in the admin's language and in alphabetical order.
 *
 * @internal
 */
final class CountryChoices
{
    private function __construct()
    {
    }

    /**
     * @param list<string> $codes ISO 3166 alpha-2
     *
     * @return list<array{name: string, title: string}>
     */
    public static function byName(array $codes, string $locale): array
    {
        $values = array_map(static fn (string $country): array => [
            'name' => $country,
            'title' => \Locale::getDisplayRegion('-' . $country, $locale),
        ], $codes);
        $collator = new \Collator($locale);
        usort($values, static fn (array $a, array $b): int => (int) $collator->compare($a['title'], $b['title']));

        return $values;
    }
}
