<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Validation;

/**
 * Describes why a configured price (as typed in the admin, e.g. "€ 7,50") cannot be charged.
 *
 * @internal
 */
final class PriceValueProblems
{
    /**
     * @param string $owner what the price belongs to, e.g. `option "Adult" of field "Ticket"`
     * @return list<string>
     */
    public static function of(mixed $price, string $owner): array
    {
        if ($price === null || $price === '') {
            return [];
        }

        $normalized = \is_string($price) ? str_replace(['€', ' ', ','], ['', '', '.'], trim($price)) : $price;
        if (! is_numeric($normalized)) {
            return [\sprintf('The price of %s is not a number.', $owner)];
        }

        return (float) $normalized < 0 ? [\sprintf('The price of %s is negative.', $owner)] : [];
    }
}
