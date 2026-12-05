<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Yiggle\FormWizardBundle\Form\Domain\Model\AvailabilitySettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Domain\Model\Reservation;
use Yiggle\FormWizardBundle\Submission\Domain\Model\ReservationState;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Submission\WebsiteWizardWalker;

/**
 * FW-991: a submission placed on the website holds its places, and the form builder shows how full each option is.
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

        new WebsiteWizardWalker($this->client)->complete('places-form', [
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
        new WebsiteWizardWalker($this->client)->complete('places-form', [
            'step' => [
                'size' => 'L',
            ],
        ]);

        $this->client->request('GET', '/admin/api/fw/forms/places-form/option-places');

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
        ], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    private function persistForm(): void
    {
        $form = new WizardForm('places-form');
        $form->setTitle('Workshop');
        $form->setAvailabilitySettings(new AvailabilitySettings(maxRegistrations: 10));
        $step = new WizardStep('step');
        $step->setTitle('Size');
        $form->addStep($step);
        $field = new WizardField('size');
        $field->setName('size');
        $field->setLabel('Size');
        $field->setType('choice_with_price');
        $field->setConfig([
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
        $step->addStepField(new WizardStepField($step, $field, 'size-field'));
        $this->em->persist($form);
        $this->em->flush();
    }
}
