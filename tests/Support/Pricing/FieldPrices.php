<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Pricing;

use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Pricing\Application\FieldType\CheckboxPrice;
use Yiggle\Hive\Pricing\Application\FieldType\ChoicePrice;
use Yiggle\Hive\Pricing\Application\FieldType\FieldPriceRegistry;
use Yiggle\Hive\Pricing\Application\FieldType\QuantityPrice;
use Yiggle\Hive\Pricing\Application\FieldType\RadioPrice;
use Yiggle\Hive\Pricing\Application\PriceCalculator;
use Yiggle\Hive\Pricing\Domain\FieldType\FieldPriceInterface;
use Yiggle\Hive\Tests\Support\Tax\EuVatTaxes;

/**
 * The price parts of field types, wired as the container does.
 */
final class FieldPrices
{
    /**
     * @param array<string, FieldPriceInterface> $extra price parts of other field types, by key
     */
    public static function registry(array $extra = []): FieldPriceRegistry
    {
        $translator = new IdentityTranslator();
        $prices = [
            CoreFieldType::CHECKBOX_WITH_PRICE => new CheckboxPrice($translator),
            CoreFieldType::RADIO_WITH_PRICE => new RadioPrice($translator),
            CoreFieldType::CHOICE_WITH_PRICE => new ChoicePrice(),
            CoreFieldType::QUANTITY_WITH_PRICE => new QuantityPrice(),
            ...$extra,
        ];

        return new FieldPriceRegistry(new ServiceLocator(array_map(static fn (FieldPriceInterface $price): \Closure => static fn (): FieldPriceInterface => $price, $prices)));
    }

    /**
     * A calculator that prices the built-in price fields and the given ones, for code that only asks which field
     * types carry a price.
     *
     * @param array<string, FieldPriceInterface> $extra
     */
    public static function calculator(array $extra = [], ?ConditionEvaluatorInterface $conditions = null): PriceCalculator
    {
        return new PriceCalculator(self::registry($extra), $conditions ?? new ConditionEvaluator(), taxes: EuVatTaxes::quoter());
    }
}
