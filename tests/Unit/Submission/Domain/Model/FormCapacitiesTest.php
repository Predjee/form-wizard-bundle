<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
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
        $field->configure([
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

    public function testAPlaceIsOneRegistrationUnlessTheFormCountsTheRowsOfAGroup(): void
    {
        $form = self::formWith($this->participants());
        $answers = $this->walkers(['10km'], ['10km'], ['5km'], ['5km']);

        self::assertFalse(FormCapacities::of($form)->countsRows());
        self::assertSame(1, FormCapacities::of($form)->places($answers));

        $form->changeAvailability($form->getAvailabilitySettings()->withPlacePerRowOf('participants'));
        $capacities = FormCapacities::of($form);
        self::assertTrue($capacities->countsRows());
        self::assertSame(4, $capacities->places($answers));
        self::assertSame(0, $capacities->places([]));
        self::assertSame(5, $capacities->placesTaken([$answers, $this->walkers(['5km'])]));
    }

    public function testAGroupThatIsGoneCountsRegistrationsAgain(): void
    {
        $form = self::formWith($this->participants());
        $form->changeAvailability($form->getAvailabilitySettings()->withPlacePerRowOf('removed'));

        self::assertFalse(FormCapacities::of($form)->countsRows());
        self::assertSame(1, FormCapacities::of($form)->places($this->walkers(['5km'], ['5km'])));
    }

    public function testAnOptionInsideARowIsCountedOncePerRowThatChoosesIt(): void
    {
        $capacities = FormCapacities::of(self::formWith($this->participants()));

        self::assertSame(3, $capacities->placesOf('step', 'participants.distance', '10km'));
        self::assertSame([
            'step' => [
                'participants.distance' => [
                    '10km' => 3,
                ],
            ],
        ], $capacities->count([
            $this->walkers(['10km'], ['10km'], ['5km']),
            $this->walkers(['10km']),
        ]));
    }

    private function participants(): Field
    {
        $field = new Field('participants');
        $field->rename('participants');
        $field->changeType('repeatable_group');
        $field->configure([
            'rowFields' => [[
                'type' => 'choice_with_price',
                'name' => 'distance',
                'options' => [
                    [
                        'value' => '10km',
                        'capacity' => 3,
                    ],
                    [
                        'value' => '5km',
                    ],
                ],
            ]],
        ]);

        return $field;
    }

    /**
     * @param list<string> ...$rows the distance chosen per row
     *
     * @return array<string, mixed>
     */
    private function walkers(array ...$rows): array
    {
        return [
            'step' => [
                'participants' => array_map(static fn (array $row): array => [
                    'distance' => $row[0],
                ], $rows),
            ],
        ];
    }

    /**
     * @param list<array<string, mixed>> $options
     */
    private function form(array $options): Form
    {
        return self::formWith($this->field($options));
    }

    /**
     * @param list<array<string, mixed>> $options
     */
    private function field(array $options): Field
    {
        $field = new Field('workshop');
        $field->rename('workshop');
        $field->changeType('choice_with_price');
        $field->configure([
            'options' => $options,
        ]);

        return $field;
    }

    private static function formWith(Field $field): Form
    {
        $form = new Form('form');
        $step = new Step('step');
        $form->addStep($step);
        $step->addStepField(new StepField($step, $field));

        return $form;
    }
}
