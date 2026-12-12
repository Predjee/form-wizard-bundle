<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Tax;

use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Pricing\Application\FieldType\FieldPriceRegistry;
use Yiggle\Hive\Pricing\Application\PriceCalculator;

/**
 * A form with € 10,00 excluding 21% VAT, € 5,45 including 9% VAT and € 3,00 without a rate:
 * total 2055, VAT 255 (210 + 45), subtotal 1800.
 */
trait VatFormFixture
{
    private function calculator(?FormPaymentSettingsRepositoryInterface $paymentSettings = null): PriceCalculator
    {
        return new PriceCalculator(new FieldPriceRegistry(new ServiceLocator([])), new ConditionEvaluator(), paymentSettings: $paymentSettings, taxes: EuVatTaxes::quoter());
    }

    private function form(): Form
    {
        $form = new Form('form');
        $step = new Step('step');
        $form->addStep($step);
        foreach ([
            'ticket' => [
                '10.00', [
                    'taxCategory' => 'standard',
                    'pricesExcludeTax' => true,
                ]],
            'snack' => [
                '5.45', [
                    'taxCategory' => 'reduced',
                ]],
            'parking' => ['3.00', []],
        ] as $name => [$price, $config]) {
            $field = new Field($name);
            $field->rename($name);
            $field->changeType('text');
            $field->configure($config);
            $stepField = new StepField($step, $field);
            $stepField->chargeBasePrice($price);
            $step->addStepField($stepField);
        }

        return $form;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function data(): array
    {
        return [
            'step' => [
                'ticket' => '',
                'snack' => '',
                'parking' => '',
            ],
        ];
    }
}
