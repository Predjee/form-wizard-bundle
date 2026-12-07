<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Commerce;

use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Commerce\Application\Pricing\PriceCalculator;
use Yiggle\Hive\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;

/**
 * A form with € 10,00 excluding 21% VAT, € 5,45 including 9% VAT and € 3,00 without a rate:
 * total 2055, VAT 255 (210 + 45), subtotal 1800.
 */
trait VatFormFixture
{
    private function calculator(?FormPaymentSettingsRepositoryInterface $paymentSettings = null): PriceCalculator
    {
        return new PriceCalculator(new WizardFieldTypeRegistry(new ServiceLocator([])), new ConditionEvaluator(), paymentSettings: $paymentSettings);
    }

    private function form(): WizardForm
    {
        $form = new WizardForm('form');
        $step = new WizardStep('step');
        $form->addStep($step);
        foreach ([
            'ticket' => [
                '10.00', [
                    'vatRate' => '21',
                    'pricesExcludeVat' => true,
                ]],
            'snack' => [
                '5.45', [
                    'vatRate' => '9',
                ]],
            'parking' => ['3.00', []],
        ] as $name => [$price, $config]) {
            $field = new WizardField($name);
            $field->setName($name);
            $field->setType('text');
            $field->setConfig($config);
            $stepField = new WizardStepField($step, $field);
            $stepField->setBasePrice($price);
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
