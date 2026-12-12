<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Form;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Pricing\Application\FieldType\FieldPriceRegistry;
use Yiggle\Hive\Pricing\Domain\FieldType\FieldPriceInterface;
use Yiggle\Hive\Tests\Fixtures\Extension\RatingFieldTypeHandler;

/**
 * Pricing prices field types through parts of its own; the core's handlers know nothing of money.
 */
final class FieldTypePartsTest extends KernelTestCase
{
    public function testOnlyThePriceFieldsAndAHostPricedTypeHaveAPricePart(): void
    {
        $fieldTypes = self::getContainer()->get(FieldTypeRegistryInterface::class);
        self::assertInstanceOf(FieldTypeRegistryInterface::class, $fieldTypes);
        $prices = self::getContainer()->get(FieldPriceRegistry::class);
        self::assertInstanceOf(FieldPriceRegistry::class, $prices);

        $priced = array_values(array_filter(array_keys($fieldTypes->all()), $prices->prices(...)));
        sort($priced);

        self::assertSame([
            RatingFieldTypeHandler::KEY,
            CoreFieldType::CHECKBOX_WITH_PRICE,
            CoreFieldType::CHOICE_WITH_PRICE,
            CoreFieldType::QUANTITY_WITH_PRICE,
            CoreFieldType::RADIO_WITH_PRICE,
        ], $priced);
    }

    public function testNoBundleHandlerImplementsAPricePart(): void
    {
        $fieldTypes = self::getContainer()->get(FieldTypeRegistryInterface::class);
        self::assertInstanceOf(FieldTypeRegistryInterface::class, $fieldTypes);

        foreach ($fieldTypes->all() as $key => $handler) {
            if (! str_starts_with($handler::class, 'Yiggle\\Hive\\Tests\\')) {
                self::assertNotInstanceOf(FieldPriceInterface::class, $handler, $key);
            }
        }
    }
}
