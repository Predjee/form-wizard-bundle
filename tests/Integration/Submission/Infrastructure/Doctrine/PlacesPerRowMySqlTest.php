<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Submission\Infrastructure\Doctrine;

use Symfony\Component\Clock\MockClock;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Application\Capacity\CapacityExceeded;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Domain\Model\ItemReference;
use Yiggle\Hive\Submission\Domain\Model\Reservation;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\DoctrineCapacityCounter;
use Yiggle\Hive\Tests\Support\Concurrency\MySqlConcurrencyTestCase;
use Yiggle\Hive\Tests\Support\Submission\Submissions;

/**
 * The rows of the stored answers, read back from MySQL's JSON column, are the places a form with a place per row
 * has given out.
 */
final class PlacesPerRowMySqlTest extends MySqlConcurrencyTestCase
{
    private const string NOW = '2026-06-01 12:00:00';

    private Form $form;

    private CapacityService $capacity;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->form = new Form('walk')->rename('Walk');
        $step = new Step('step');
        $this->form->addStep($step);
        $participants = new Field('participants');
        $participants->rename('participants');
        $participants->changeType('repeatable_group');
        $participants->configure([
            'rowFields' => [[
                'type' => 'choice_with_price',
                'name' => 'distance',
                'options' => [[
                    'label' => '10 km',
                    'value' => '10km',
                    'capacity' => 5,
                ]],
            ]],
        ]);
        $step->addStepField(new StepField($step, $participants));
        $this->form->changeAvailability($this->form->getAvailabilitySettings()->withMaxRegistrations(6)->withPlacePerRowOf('participants'));
        $this->em->persist($this->form);

        $family = Submissions::make($this->form, 'family', $this->walkers(4), SubmissionStatus::Completed);
        $refunded = Submissions::make($this->form, 'refunded', $this->walkers(2), SubmissionStatus::Completed);
        $now = new \DateTimeImmutable(self::NOW);
        $released = new Reservation($refunded, ItemReference::form('walk'), 2, $now->modify('+30 minutes'), $now);
        $released->release($now);
        $this->em->persist($family);
        $this->em->persist($refunded);
        $this->em->persist($released);
        $this->em->flush();
        $this->em->clear();

        $this->capacity = new CapacityService(new DoctrineCapacityCounter($this->em), clock: new MockClock(self::NOW));
    }

    public function testFourRowsTakeFourPlacesAndReleasedPlacesDoNotCount(): void
    {
        self::assertSame([
            'taken' => 4,
            'max' => 6,
        ], $this->capacity->places($this->form));
        self::assertSame(2, $this->capacity->left($this->form, ItemReference::form('walk')));
        self::assertSame(4, $this->capacity->optionPlaces($this->form)[ItemReference::option('walk', 'step', 'participants.distance', '10km')->value]['taken']);
    }

    public function testRowsBeyondThePlacesLeftAreRefused(): void
    {
        $this->capacity->assertAvailable($this->form, $this->walkers(1));

        $this->expectExceptionObject(new CapacityExceeded(CapacityService::FULL));
        $this->capacity->assertAvailable($this->form, $this->walkers(3));
    }

    /**
     * @return array<string, mixed>
     */
    private function walkers(int $rows): array
    {
        return [
            'step' => [
                'participants' => array_fill(0, $rows, [
                    'distance' => '10km',
                ]),
            ],
        ];
    }
}
