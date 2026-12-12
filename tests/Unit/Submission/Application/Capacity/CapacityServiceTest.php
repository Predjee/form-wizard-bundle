<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Capacity;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Application\Capacity\CapacityExceeded;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Tests\Support\Submission\InMemoryCapacityCounter;

final class CapacityServiceTest extends TestCase
{
    private const string NOW = '2026-06-01 12:00:00';

    private Form $form;

    protected function setUp(): void
    {
        $this->form = new Form('form');
    }

    public function testFormWithoutLimitsRunsTheOperationWithoutLocking(): void
    {
        $counter = new InMemoryCapacityCounter();
        $service = $this->service($counter);

        self::assertFalse($service->hasLimits($this->form));
        self::assertSame('saved', $service->guard($this->form, [], static fn (): string => 'saved'));
        self::assertSame(0, $counter->exclusiveRuns);
    }

    public function testClosingMomentInThePastClosesTheForm(): void
    {
        $service = $this->service(new InMemoryCapacityCounter());

        $this->form->changeAvailability($this->form->getAvailabilitySettings()->withOpenUntil(new \DateTimeImmutable('2026-06-01 11:59:59')));
        self::assertTrue($service->hasLimits($this->form));
        self::assertSame(CapacityService::CLOSED, $service->unavailability($this->form));

        $this->form->changeAvailability($this->form->getAvailabilitySettings()->withOpenUntil(new \DateTimeImmutable('2026-06-01 12:00:01')));
        self::assertNull($service->unavailability($this->form));
    }

    public function testFormIsFullOnceTheMaximumIsTaken(): void
    {
        $service = $this->service(new InMemoryCapacityCounter([[], []]));

        $this->form->changeAvailability($this->form->getAvailabilitySettings()->withMaxRegistrations(3));
        self::assertNull($service->unavailability($this->form));

        $this->form->changeAvailability($this->form->getAvailabilitySettings()->withMaxRegistrations(2));
        self::assertSame(CapacityService::FULL, $service->unavailability($this->form));
    }

    public function testOpenPaymentsAreReservedForTheConfiguredMinutes(): void
    {
        $this->form->changeAvailability($this->form->getAvailabilitySettings()->withMaxRegistrations(10));

        $default = new InMemoryCapacityCounter();
        $this->service($default)->unavailability($this->form);
        self::assertEquals(new \DateTimeImmutable('2026-06-01 11:30:00'), $default->reservedSince);

        $configured = new InMemoryCapacityCounter();
        new CapacityService($configured, 5, new MockClock(self::NOW))->unavailability($this->form);
        self::assertEquals(new \DateTimeImmutable('2026-06-01 11:55:00'), $configured->reservedSince);
    }

    public function testPlacesReportTakenAndMaximum(): void
    {
        $service = $this->service(new InMemoryCapacityCounter([[], [], []]));

        self::assertSame([
            'taken' => 3,
            'max' => null,
        ], $service->places($this->form));

        $this->form->changeAvailability($this->form->getAvailabilitySettings()->withMaxRegistrations(20));
        self::assertSame([
            'taken' => 3,
            'max' => 20,
        ], $service->places($this->form));
    }

    public function testFullOptionsListsOnlyOptionsWithoutPlacesLeft(): void
    {
        $this->addWorkshops();
        $service = $this->service(new InMemoryCapacityCounter([
            $this->choose('pottery', ['early']),
            $this->choose('pottery', ['early', 'late']),
            $this->choose('painting', []),
        ]));

        self::assertTrue($service->hasLimits($this->form));
        self::assertSame([
            'step' => [
                'workshop' => ['pottery'],
                'slots' => ['early'],
            ],
        ], $service->fullOptions($this->form));
    }

    public function testOwnChoiceBeyondTheLastPlaceIsRefused(): void
    {
        $this->addWorkshops();
        $service = $this->service(new InMemoryCapacityCounter([$this->choose('pottery', ['early'])]));

        // One pottery place and one early slot are left: taking exactly those is fine.
        $service->assertAvailable($this->form, $this->choose('pottery', ['early', 'late']));

        $full = $this->service(new InMemoryCapacityCounter([
            $this->choose('pottery', ['early']),
            $this->choose('painting', ['early']),
        ]));

        $this->expectExceptionObject(new CapacityExceeded(CapacityService::OPTION_FULL));
        $full->assertAvailable($this->form, $this->choose('painting', ['early']));
    }

    public function testGuardChecksInsideTheLockAndSkipsTheOperationWhenFull(): void
    {
        $counter = new InMemoryCapacityCounter([[]]);
        $this->form->changeAvailability($this->form->getAvailabilitySettings()->withMaxRegistrations(1));
        $ran = false;

        try {
            $this->service($counter)->guard($this->form, [], static function () use (&$ran): void {
                $ran = true;
            });
            self::fail('Expected the form to be full.');
        } catch (CapacityExceeded $exception) {
            self::assertSame(CapacityService::FULL, $exception->reason);
        }

        self::assertFalse($ran);
        self::assertSame(1, $counter->exclusiveRuns);
    }

    public function testExcludedSubmissionIsPassedToTheCounter(): void
    {
        $this->addWorkshops();
        $this->form->changeAvailability($this->form->getAvailabilitySettings()->withMaxRegistrations(5));
        $counter = new InMemoryCapacityCounter();

        self::assertSame('started', $this->service($counter)->guard(
            $this->form,
            $this->choose('pottery', []),
            static fn (): string => 'started',
            'own-submission',
        ));
        self::assertSame('own-submission', $counter->excluded);
    }

    public function testEveryParticipantTakesAPlaceWhenThePlacesAreRows(): void
    {
        $this->addParticipants();
        $this->form->changeAvailability($this->form->getAvailabilitySettings()->withMaxRegistrations(6)->withPlacePerRowOf('participants'));
        $service = $this->service(new InMemoryCapacityCounter([$this->walkers('10km', '10km')]));

        self::assertSame([
            'taken' => 2,
            'max' => 6,
        ], $service->places($this->form));
        self::assertCount(4, array_filter($service->items($this->form, $this->walkers('5km', '5km', '5km', '5km')), static fn (\Yiggle\Hive\Submission\Domain\Model\ItemReference $item): bool => $item->value === 'form:form'));
        $service->assertAvailable($this->form, $this->walkers('5km', '5km', '5km', '5km'));

        $this->expectExceptionObject(new CapacityExceeded(CapacityService::FULL));
        $service->assertAvailable($this->form, $this->walkers('5km', '5km', '5km', '5km', '5km'));
    }

    public function testAnOptionInsideARowTakesAPlacePerRowThatChoosesIt(): void
    {
        $this->addParticipants();
        $service = $this->service(new InMemoryCapacityCounter());

        $service->assertAvailable($this->form, $this->walkers('10km', '10km', '10km', '5km'));
        self::assertSame([
            'step' => [
                'participants.distance' => ['10km'],
            ],
        ], $this->service(new InMemoryCapacityCounter([$this->walkers('10km', '10km', '10km')]))->fullOptions($this->form));

        $this->expectExceptionObject(new CapacityExceeded(CapacityService::OPTION_FULL));
        $service->assertAvailable($this->form, $this->walkers('10km', '10km', '10km', '10km'));
    }

    public function testARegistrationStaysOnePlaceWithoutARowSetting(): void
    {
        $this->addParticipants();
        $this->form->changeAvailability($this->form->getAvailabilitySettings()->withMaxRegistrations(2));
        $service = $this->service(new InMemoryCapacityCounter([$this->walkers('5km', '5km', '5km')]));

        self::assertSame(1, $service->places($this->form)['taken']);
        $service->assertAvailable($this->form, $this->walkers('5km', '5km', '5km'));
    }

    private function service(InMemoryCapacityCounter $counter): CapacityService
    {
        return new CapacityService($counter, clock: new MockClock(self::NOW));
    }

    /**
     * A single-choice workshop (pottery 2 places, painting unlimited) and multiple-choice slots (early 2, late 3).
     */
    private function addWorkshops(): void
    {
        $step = new Step('step');
        $this->form->addStep($step);
        $this->addChoice($step, 'workshop', [
            [
                'label' => 'Pottery',
                'value' => 'pottery',
                'capacity' => 2,
            ],
            [
                'label' => 'Painting',
                'value' => 'painting',
            ],
        ]);
        $this->addChoice($step, 'slots', [
            [
                'label' => 'Early',
                'value' => 'early',
                'capacity' => '2',
            ],
            [
                'label' => 'Late',
                'value' => 'late',
                'capacity' => 3,
            ],
        ]);
    }

    /**
     * @param list<array<string, mixed>> $options
     */
    private function addChoice(Step $step, string $name, array $options): void
    {
        $field = new Field($name);
        $field->rename($name);
        $field->changeType('choice_with_price');
        $field->configure([
            'options' => $options,
        ]);
        $step->addStepField(new StepField($step, $field));
    }

    /**
     * @param list<string> $slots
     * @return array<string, mixed>
     */
    private function choose(string $workshop, array $slots): array
    {
        return [
            'step' => [
                'workshop' => $workshop,
                'slots' => $slots,
            ],
        ];
    }

    /**
     * A participants group per row with a distance: 10 km has 3 places, 5 km has none set.
     */
    private function addParticipants(): void
    {
        $step = new Step('step');
        $this->form->addStep($step);
        $field = new Field('participants');
        $field->rename('participants');
        $field->changeType('repeatable_group');
        $field->configure([
            'rowFields' => [[
                'type' => 'choice_with_price',
                'name' => 'distance',
                'options' => [
                    [
                        'label' => '10 km',
                        'value' => '10km',
                        'capacity' => 3,
                    ],
                    [
                        'label' => '5 km',
                        'value' => '5km',
                    ],
                ],
            ]],
        ]);
        $step->addStepField(new StepField($step, $field));
    }

    /**
     * @return array<string, mixed>
     */
    private function walkers(string ...$distances): array
    {
        return [
            'step' => [
                'participants' => array_map(static fn (string $distance): array => [
                    'distance' => $distance,
                ], $distances),
            ],
        ];
    }
}
