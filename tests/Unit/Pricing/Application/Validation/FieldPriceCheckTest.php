<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Pricing\Application\Validation;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Pricing\Application\Validation\FieldPriceCheck;

final class FieldPriceCheckTest extends TestCase
{
    public function testChargeablePricesAreNoProblem(): void
    {
        $form = $this->form([
            'price' => '€ 7,50',
            'options' => [[
                'label' => 'Small',
                'price' => '0',
            ]],
        ], basePrice: '12.00');

        self::assertSame([], new FieldPriceCheck()->problems($form));
    }

    public function testEveryPriceThatCannotBeChargedIsReported(): void
    {
        $form = $this->form([
            'price' => 'ten',
            'options' => [
                [
                    'label' => 'Small',
                    'price' => 'free',
                ],
                [
                    'label' => 'Large',
                    'price' => '-1',
                ],
            ],
            'rowFields' => [[
                'name' => 'meal',
                'price' => 'x',
            ]],
        ], basePrice: '-2');

        self::assertSame([
            'The price of option "Small" of field "size" in step "Details" is not a number.',
            'The price of option "Large" of field "size" in step "Details" is negative.',
            'The price of row field "meal" of field "size" in step "Details" is not a number.',
            'The price of field "size" in step "Details" is not a number.',
            'The price of field "size" in step "Details" is negative.',
        ], new FieldPriceCheck()->problems($form));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function form(array $config, ?string $basePrice = null): Form
    {
        $form = new Form('form-1');
        $step = new Step('step-1');
        $step->retitle('Details');
        $form->addStep($step);

        $field = new Field();
        $field->rename('size')->relabel('size')->changeType('choice')->configure($config);
        $stepField = new StepField($step, $field);
        $stepField->chargeBasePrice($basePrice);
        $step->addStepField($stepField);

        return $form;
    }
}
