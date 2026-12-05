<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Application\Availability;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\FormWizardBundle\Form\Domain\Model\AvailabilitySettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Application\Availability\SubmissionReservations;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityExceeded;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;
use Yiggle\FormWizardBundle\Submission\Domain\Model\ItemReference;
use Yiggle\FormWizardBundle\Submission\Domain\Model\Reservation;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Support\Submission\InMemoryCapacityCounter;
use Yiggle\FormWizardBundle\Tests\Support\Submission\InMemoryReservations;
use Yiggle\FormWizardBundle\Tests\Support\Submission\RecordingAvailability;

final class SubmissionReservationsTest extends TestCase
{
    private const string NOW = '2026-06-01 12:00:00';

    private WizardForm $form;

    private InMemoryReservations $reservations;

    protected function setUp(): void
    {
        $this->form = new WizardForm('form');
        $this->form->setAvailabilitySettings(new AvailabilitySettings(maxRegistrations: 10));
        $step = new WizardStep('step');
        $field = new WizardField('size');
        $field->setName('size');
        $field->setType('choice_with_price');
        $field->setConfig([
            'options' => [[
                'label' => 'Large',
                'value' => 'L',
                'capacity' => 5,
            ], [
                'label' => 'Small',
                'value' => 'S',
            ]],
        ]);
        $this->form->addStep($step);
        $step->addStepField(new WizardStepField($step, $field));
        $this->reservations = new InMemoryReservations();
    }

    public function testAnUnpaidSubmissionHoldsTheFormAndItsChosenOptionForTheReservationPeriod(): void
    {
        $availability = new RecordingAvailability();
        $submission = $this->submission(SubmissionStatus::AwaitingPayment);

        $this->service($availability)->place($this->form, $submission, [
            'step' => [
                'size' => 'L',
            ],
        ]);

        self::assertSame([
            'reserve form:form 1 sub until 12:30',
            'reserve form:form:option:step:size:L 1 sub until 12:30',
        ], $availability->calls);
    }

    public function testAFreeSubmissionConfirmsItsPlacesAtOnce(): void
    {
        $availability = new RecordingAvailability();

        $this->service($availability)->place($this->form, $this->submission(SubmissionStatus::Completed), [
            'step' => [
                'size' => 'S',
            ],
        ]);

        self::assertSame(['reserve form:form 1 sub until 12:30', 'confirm sub'], $availability->calls);
    }

    public function testAnItemWithoutPlacesLeftRefusesTheSubmission(): void
    {
        $this->expectException(CapacityExceeded::class);
        $this->expectExceptionMessage('full');

        $this->service(new RecordingAvailability(left: 0))->place($this->form, $this->submission(SubmissionStatus::AwaitingPayment), []);
    }

    public function testReleaseAndConfirmReachEveryAvailability(): void
    {
        $own = new RecordingAvailability();
        $shop = new RecordingAvailability('shop:');
        $service = $this->service($own, $shop);
        $submission = $this->submission(SubmissionStatus::AwaitingPayment);

        $service->release($submission);
        $service->confirm($submission);

        self::assertSame(['release sub', 'confirm sub'], $own->calls);
        self::assertSame(['release sub', 'confirm sub'], $shop->calls);
    }

    public function testHeldPlacesCountOnlyActiveReservationsOnce(): void
    {
        $submission = $this->submission(SubmissionStatus::Completed);
        $now = new \DateTimeImmutable(self::NOW);
        $form = new Reservation($submission, ItemReference::form('form'), 1, $now->modify('+30 minutes'), $now);
        $option = new Reservation($submission, ItemReference::option('form', 'step', 'size', 'L'), 1, $now->modify('+30 minutes'), $now);
        $this->reservations->save($form, $option);
        $service = $this->service(new RecordingAvailability());

        self::assertSame(1, $service->heldPlaces($submission));

        $form->release($now);
        $option->release($now);
        self::assertSame(0, $service->heldPlaces($submission));
    }

    private function service(RecordingAvailability ...$availabilities): SubmissionReservations
    {
        $clock = new MockClock(self::NOW);

        return new SubmissionReservations(new CapacityService(new InMemoryCapacityCounter(), 30, $clock), $this->reservations, $availabilities, $clock);
    }

    private function submission(SubmissionStatus $status): WizardSubmission
    {
        return new WizardSubmission('sub')->setForm($this->form)->setStatus($status);
    }
}
