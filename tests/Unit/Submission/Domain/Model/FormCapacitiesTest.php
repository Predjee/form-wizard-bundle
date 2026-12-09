<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Submission\Domain\Model\FormCapacities;
use Yiggle\Hive\Submission\Domain\Model\ItemReference;

final class FormCapacitiesTest extends TestCase
{
    public function testOnlyOptionsWithAWholeCapacityHavePlaces(): void
    {
        $capacities = FormCapacities::of($this->form([
            [
                'value' => 'pottery',
                'capacity' => 2,
            ],
            [
                'value' => 'painting',
            ],
            [
                'value' => 'weaving',
                'capacity' => '3',
            ],
            [
                'value' => 'broken',
                'capacity' => -1,
            ],
        ]));

        self::assertTrue($capacities->hasOptionPlaces());
        self::assertSame([2, 0, 3, 0], [
            $capacities->placesOf('step', 'workshop', 'pottery'),
            $capacities->placesOf('step', 'workshop', 'painting'),
            $capacities->placesOf('step', 'workshop', 'weaving'),
            $capacities->placesOf('step', 'workshop', 'broken'),
        ]);
        self::assertSame(['pottery', 'weaving'], array_map(static fn (array $option): string => $option[2], iterator_to_array($capacities->optionItems(), false)));
    }

    public function testCountsEveryChosenOptionWithPlacesOncePerSubmission(): void
    {
        $capacities = FormCapacities::of($this->form([
            [
                'value' => 'pottery',
                'capacity' => 2,
            ],
            [
                'value' => 'painting',
            ],
        ]));

        self::assertSame([
            'step' => [
                'workshop' => [
                    'pottery' => 2,
                ],
            ],
        ], $capacities->count([
            [
                'step' => [
                    'workshop' => 'pottery',
                ],
            ],
            [
                'step' => [
                    'workshop' => ['pottery', 'painting'],
                ],
            ],
            [
                'other' => [
                    'workshop' => 'pottery',
                ],
            ],
        ]));
    }

    public function testSourcedOptionsNameTheItemsTheyReserve(): void
    {
        $field = $this->field([]);
        $field->setConfig([
            'optionSource' => 'workshops',
        ]);
        $field->useSourcedOptions([
            [
                'label' => 'Morning',
                'value' => 'morning',
                'itemReference' => 'workshop:morning',
            ],
            [
                'label' => 'Evening',
                'value' => 'evening',
            ],
        ]);
        $capacities = FormCapacities::of(self::formWith($field));

        self::assertFalse($capacities->hasOptionPlaces());
        self::assertTrue($capacities->hasSourcedItems());
        self::assertEquals([new ItemReference('workshop:morning')], $capacities->sourcedItems([
            'step' => [
                'workshop' => ['morning', 'evening'],
            ],
        ]));
    }

    /**
     * @param list<array<string, mixed>> $options
     */
    private function form(array $options): WizardForm
    {
        return self::formWith($this->field($options));
    }

    /**
     * @param list<array<string, mixed>> $options
     */
    private function field(array $options): WizardField
    {
        $field = new WizardField('workshop');
        $field->setName('workshop');
        $field->setType('choice_with_price');
        $field->setConfig([
            'options' => $options,
        ]);

        return $field;
    }

    private static function formWith(WizardField $field): WizardForm
    {
        $form = new WizardForm('form');
        $step = new WizardStep('step');
        $form->addStep($step);
        $step->addStepField(new WizardStepField($step, $field));

        return $form;
    }
}
