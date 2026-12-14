<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Application\Order;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Ordering\Application\Order\BillingDetailsReader;
use Yiggle\Hive\Ordering\Domain\Model\BillingDetails;

final class BillingDetailsReaderTest extends TestCase
{
    private const array ANSWERS = [
        'first' => ' Ada ',
        'last' => 'Jansen',
        'street' => 'Kerkstraat 12',
        'postal' => '3511 AB',
        'city' => 'Utrecht',
        'reference' => 'PO-4711',
    ];

    public function testABusinessBuyerGivesNameAddressAndReference(): void
    {
        $billing = new BillingDetailsReader()->read(self::form(), [
            'step' => self::ANSWERS,
        ], true);

        self::assertEquals(new BillingDetails('Ada Jansen', 'Kerkstraat 12', '3511 AB', 'Utrecht', 'PO-4711'), $billing);
    }

    public function testAConsumerHasNoReference(): void
    {
        $billing = new BillingDetailsReader()->read(self::form(), [
            'step' => self::ANSWERS,
        ], false);

        self::assertNull($billing->reference);
        self::assertSame('Ada Jansen', $billing->name);
    }

    public function testAFormThatAsksNothingGivesEmptyDetails(): void
    {
        self::assertEquals(new BillingDetails(), new BillingDetailsReader()->read(self::form(), [
            'step' => [
                'first' => '  ',
            ],
        ], true));
    }

    private static function form(): Form
    {
        $form = new Form('form');
        $step = new Step('step');
        $form->addStep($step);
        foreach ([
            'first' => FieldRole::FirstName,
            'last' => FieldRole::LastName,
            'street' => FieldRole::BillingStreet,
            'postal' => FieldRole::BillingPostalCode,
            'city' => FieldRole::BillingCity,
            'reference' => FieldRole::BuyerReference,
        ] as $name => $role) {
            $field = new Field($name);
            $field->rename($name);
            $field->changeType('text');
            $field->configure([
                'role' => $role->value,
            ]);
            $step->addStepField(new StepField($step, $field));
        }

        return $form;
    }
}
