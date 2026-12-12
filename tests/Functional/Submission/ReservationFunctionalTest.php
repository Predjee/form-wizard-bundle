<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Yiggle\Hive\Form\Domain\Model\AvailabilitySettings;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Domain\Model\Reservation;
use Yiggle\Hive\Submission\Domain\Model\ReservationState;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Submission\WebsiteFlowWalker;

/**
 * A submission placed on the website holds its places, and the form builder shows how full each option is.
 */
final class ReservationFunctionalTest extends FunctionalTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
    }

    public function testAFreeSubmissionKeepsThePlacesOfTheFormAndItsOption(): void
    {
        $this->persistForm();

        new WebsiteFlowWalker($this->client)->complete('places-form', [
            'step' => [
                'size' => 'L',
            ],
        ]);

        $reservations = $this->em->getRepository(Reservation::class)->findBy([], [
            'itemReference' => 'ASC',
        ]);
        self::assertSame(['form:places-form', 'form:places-form:option:step:size:L'], array_map(static fn (Reservation $reservation): string => $reservation->getItem()->value, $reservations));
        self::assertSame([ReservationState::Confirmed, ReservationState::Confirmed], array_map(static fn (Reservation $reservation): ReservationState => $reservation->getState(), $reservations));
    }

    public function testTheBuilderShowsTheTakenPlacesPerOption(): void
    {
        $this->persistForm();
        new WebsiteFlowWalker($this->client)->complete('places-form', [
            'step' => [
                'size' => 'L',
            ],
        ]);

        $this->client->request('GET', '/admin/api/hive/forms/places-form/option-places');

        self::assertResponseIsSuccessful();
        self::assertSame([
            'fields' => [
                'size-field' => [
                    'L' => [
                        'taken' => 1,
                        'waiting' => 0,
                    ],
                ],
            ],
            'rows' => [],
        ], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    public function testEveryParticipantTakesAPlaceAndAGroupBeyondThePlacesLeftIsRefused(): void
    {
        $this->persistWalkForm();

        $this->register(4);
        self::assertResponseRedirects();

        $reservations = $this->em->getRepository(Reservation::class)->findBy([], [
            'itemReference' => 'ASC',
        ]);
        self::assertSame([
            'form:walk-form' => 4,
            'form:walk-form:option:step:participants.distance:10km' => 4,
        ], array_combine(
            array_map(static fn (Reservation $reservation): string => $reservation->getItem()->value, $reservations),
            array_map(static fn (Reservation $reservation): int => $reservation->getQuantity(), $reservations),
        ));

        $this->client->request('GET', '/admin/api/hive/forms/walk-form/option-places');
        self::assertSame([
            'participants-field' => [
                'distance' => [
                    '10km' => [
                        'taken' => 4,
                        'waiting' => 0,
                    ],
                ],
            ],
        ], json_decode((string) $this->client->getResponse()->getContent(), true)['rows'] ?? null);

        $this->register(2);
        self::assertStringContainsString('All places have been taken.', (string) $this->client->getResponse()->getContent());
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne("SELECT COUNT(*) FROM hive_submission WHERE form_uuid = 'walk-form' AND status = 'completed'"));
    }

    private function persistWalkForm(): void
    {
        $form = new Form('walk-form');
        $form->rename('Walk');
        $form->changeAvailability(new AvailabilitySettings(maxRegistrations: 5, placePerRowOf: 'participants'));
        $step = new Step('step');
        $step->retitle('Walkers');
        $form->addStep($step);
        $field = new Field('participants');
        $field->rename('participants');
        $field->relabel('Participants');
        $field->changeType('repeatable_group');
        $field->configure([
            'rowFields' => [[
                'type' => 'choice_with_price',
                'name' => 'distance',
                'label' => 'Distance',
                'presentation' => 'radio',
                'options' => [[
                    'label' => '10 km',
                    'value' => '10km',
                    'capacity' => 10,
                ]],
            ]],
        ]);
        $step->addStepField(new StepField($step, $field, 'participants-field'));
        $this->em->persist($form);
        $this->em->flush();
    }

    /**
     * Posts the one-step walk form with a walker per row; the flow walker only fills in rows the page renders.
     */
    private function register(int $rows): void
    {
        $this->client->getCookieJar()->clear();
        $form = $this->client->request('GET', '/_hive/form/walk-form')->filter('button[name$="[finish]"]')->form();
        $values = $form->getPhpValues();
        $values['hive_flow']['step']['participants'] = array_fill(0, $rows, [
            'distance' => '10km',
        ]);
        $this->client->request('POST', $form->getUri(), $values);
    }

    private function persistForm(): void
    {
        $form = new Form('places-form');
        $form->rename('Workshop');
        $form->changeAvailability(new AvailabilitySettings(maxRegistrations: 10));
        $step = new Step('step');
        $step->retitle('Size');
        $form->addStep($step);
        $field = new Field('size');
        $field->rename('size');
        $field->relabel('Size');
        $field->changeType('choice_with_price');
        $field->configure([
            'presentation' => 'radio',
            'options' => [[
                'label' => 'Large',
                'value' => 'L',
                'capacity' => 5,
            ], [
                'label' => 'Small',
                'value' => 'S',
            ]],
        ]);
        $step->addStepField(new StepField($step, $field, 'size-field'));
        $this->em->persist($form);
        $this->em->flush();
    }
}
