<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\Application\Payment;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Commerce\Application\OrderLine\OrderLineSourceInterface;
use Yiggle\Hive\Commerce\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\Hive\Commerce\Application\Payment\FormCharges;
use Yiggle\Hive\Commerce\Domain\Model\PaymentMode;
use Yiggle\Hive\Commerce\Domain\Model\PaymentSettings;
use Yiggle\Hive\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\Hive\Form\Application\Pricing\FormPrices;
use Yiggle\Hive\Form\Domain\FieldType\PriceAwareFieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Tests\Support\Commerce\InMemoryFormPaymentSettings;

/**
 * ADR 025: a form costs money through its prices, never through the *Payment* tab, and collects online only when it
 * costs money and visitors pay online.
 */
final class FormChargesTest extends TestCase
{
    /**
     * @param array{type: string, config?: array<string, mixed>, basePrice?: string} $field
     */
    #[DataProvider('prices')]
    public function testEveryKindOfPriceMakesTheFormCostMoney(array $field, ?string $fixedAmount, bool $costsMoney): void
    {
        $form = self::form($field);

        self::assertSame($costsMoney, $this->charges($form, new PaymentSettings(fixedAmount: $fixedAmount))->costsMoney($form));
    }

    /**
     * @return iterable<string, array{0: array{type: string, config?: array<string, mixed>, basePrice?: string}, 1: string|null, 2: bool}>
     */
    public static function prices(): iterable
    {
        yield 'a question without a price' => [[
            'type' => 'text',
        ], null, false];
        yield 'a price field' => [[
            'type' => 'priced',
        ], null, true];
        yield 'a price field in a repeating group' => [[
            'type' => 'group',
            'config' => [
                'rowFields' => [[
                    'type' => 'priced',
                    'name' => 'meal',
                ]],
            ],
        ], null, true];
        yield 'a base price on a question' => [[
            'type' => 'text',
            'basePrice' => '2.50',
        ], null, true];
        yield 'a base price of zero' => [[
            'type' => 'text',
            'basePrice' => '0.00',
        ], null, false];
        yield 'a fixed amount' => [[
            'type' => 'text',
        ], '15', true];
        yield 'a fixed amount of zero' => [[
            'type' => 'text',
        ], '0', false];
    }

    public function testOrderLinesOfTheKindMakeTheFormCostMoney(): void
    {
        $form = self::form([
            'type' => 'text',
        ]);
        $source = self::createStub(OrderLineSourceInterface::class);
        $lines = new OrderLineSourceRegistry(new ServiceLocator([
            'cart' => static fn (): OrderLineSourceInterface => $source,
        ]), [
            'cart' => 'form',
        ]);

        self::assertTrue(new FormCharges(self::fieldPrices(), InMemoryFormPaymentSettings::with($form, new PaymentSettings()), $lines)->costsMoney($form));
    }

    public function testOnlyAFormThatCostsMoneyAndIsPaidOnlineCollectsOnline(): void
    {
        $priced = self::form([
            'type' => 'priced',
        ]);
        $free = self::form([
            'type' => 'text',
        ]);

        self::assertTrue($this->charges($priced, new PaymentSettings(PaymentMode::Online))->collectsOnline($priced));
        self::assertFalse($this->charges($priced, new PaymentSettings(PaymentMode::Offline))->collectsOnline($priced));
        self::assertFalse($this->charges($free, new PaymentSettings(PaymentMode::Online))->collectsOnline($free));
    }

    private function charges(WizardForm $form, PaymentSettings $settings): FormCharges
    {
        return new FormCharges(self::fieldPrices(), InMemoryFormPaymentSettings::with($form, $settings));
    }

    private static function fieldPrices(): FormPrices
    {
        $priced = self::createStubForIntersectionOfInterfaces([WizardFieldTypeHandlerInterface::class, PriceAwareFieldTypeHandlerInterface::class]);
        $plain = self::createStub(WizardFieldTypeHandlerInterface::class);

        return new FormPrices(new WizardFieldTypeRegistry(new ServiceLocator([
            'priced' => static fn (): object => $priced,
            'text' => static fn (): object => $plain,
            'group' => static fn (): object => $plain,
        ])));
    }

    /**
     * @param array{type: string, config?: array<string, mixed>, basePrice?: string} $definition
     */
    private static function form(array $definition): WizardForm
    {
        $form = new WizardForm('form');
        $step = new WizardStep('step');
        $form->addStep($step);
        $field = new WizardField('field');
        $field->setName('field');
        $field->setType($definition['type']);
        $field->setConfig($definition['config'] ?? []);
        $stepField = new WizardStepField($step, $field);
        $stepField->setBasePrice($definition['basePrice'] ?? null);
        $step->addStepField($stepField);

        return $form;
    }
}
