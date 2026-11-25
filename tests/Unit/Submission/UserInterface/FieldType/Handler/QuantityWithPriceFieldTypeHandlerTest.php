<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\UserInterface\FieldType\Handler;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\QuantityWithPriceFieldTypeHandler;

final class QuantityWithPriceFieldTypeHandlerTest extends TestCase
{
    public function testPriceIsQuantityTimesUnitPriceInCents(): void
    {
        $handler = new QuantityWithPriceFieldTypeHandler(new IdentityTranslator());
        $config = [
            'price' => '15,10',
            'maxQuantity' => 5,
        ];

        self::assertSame(4530, $handler->calculatePriceInCents($config, 3));
        self::assertSame(4530, $handler->calculatePriceInCents($config, '3'));
        self::assertSame('3 × 15,10', $handler->getReceiptDescription($config, 3));
    }

    public function testIgnoresQuantitiesOutsideTheLimits(): void
    {
        $handler = new QuantityWithPriceFieldTypeHandler(new IdentityTranslator());

        self::assertSame(0, $handler->calculatePriceInCents([
            'price' => 10,
            'maxQuantity' => 2,
        ], 3));
        self::assertSame(0, $handler->calculatePriceInCents([
            'price' => 10,
        ], -1));
        self::assertSame(0, $handler->calculatePriceInCents([
            'price' => -10,
        ], 1));
        self::assertNull($handler->getReceiptDescription([
            'price' => 10,
        ], 0));
    }
}
