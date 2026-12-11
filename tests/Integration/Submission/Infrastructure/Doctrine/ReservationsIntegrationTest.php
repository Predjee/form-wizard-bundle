<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Submission\Infrastructure\Doctrine;

use Symfony\Component\Clock\MockClock;
use Yiggle\Hive\Form\Domain\Model\AvailabilitySettings;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Submission\Application\Availability\FormPlacesAvailability;
use Yiggle\Hive\Submission\Application\Availability\ItemUnavailable;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Domain\Model\ItemReference;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\DoctrineCapacityCounter;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\ReservationRepository;
use Yiggle\Hive\Tests\Integration\IntegrationTestCase;

/**
 * The bundle's availability on the database: places are counted over the submissions as before, and a
 * released reservation takes its submission out of that count.
 */
final class ReservationsIntegrationTest extends IntegrationTestCase
{
    private const string NOW = '2026-06-01 12:00:00';

    private FormPlacesAvailability $availability;

    private ReservationRepository $reservations;

    private ItemReference $item;

    private MockClock $clock;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $form = new Form('form');
        $form->rename('Two places');
        $form->changeAvailability(new AvailabilitySettings(maxRegistrations: 2));
        $this->em->persist($form);
        foreach (['paid', 'unpaid'] as $uuid) {
            $this->em->persist(\Yiggle\Hive\Tests\Support\Submission\Submissions::make($form, $uuid, data: [], status: $uuid === 'paid' ? SubmissionStatus::Completed : SubmissionStatus::AwaitingPayment));
        }
        $this->em->flush();

        $this->clock = $clock = new MockClock(self::NOW);
        $this->reservations = new ReservationRepository($this->em);
        $container = self::getContainer();
        $forms = $container->get(FormRepositoryInterface::class);
        $submissions = $container->get(SubmissionRepositoryInterface::class);
        \assert($forms instanceof FormRepositoryInterface && $submissions instanceof SubmissionRepositoryInterface);
        $this->availability = new FormPlacesAvailability(new CapacityService(new DoctrineCapacityCounter($this->em), 30, new MockClock()), $forms, $submissions, $this->reservations, $clock);
        $this->item = ItemReference::form('form');
    }

    public function testAFullFormRefusesAnotherReservationButRenewsAnExistingOne(): void
    {
        $until = new \DateTimeImmutable(self::NOW)->modify('+30 minutes');
        $this->availability->reserve($this->item, 1, 'paid', $until);
        $this->availability->reserve($this->item, 1, 'unpaid', $until);
        $this->availability->reserve($this->item, 1, 'unpaid', $until->modify('+5 minutes'));

        self::assertSame(0, $this->availability->left($this->item));
        $this->em->persist(\Yiggle\Hive\Tests\Support\Submission\Submissions::make($this->form(), 'late', data: [], status: SubmissionStatus::AwaitingPayment));
        $this->em->flush();

        $this->expectException(ItemUnavailable::class);
        $this->availability->reserve($this->item, 1, 'late', $until);
    }

    public function testAReleasedSubmissionGivesItsPlaceBackAndTakesItAgainWhenPaid(): void
    {
        $this->availability->reserve($this->item, 1, 'unpaid', new \DateTimeImmutable(self::NOW)->modify('+30 minutes'));

        $this->availability->release('unpaid');
        self::assertSame(1, $this->availability->left($this->item));

        $this->availability->confirm('unpaid');
        self::assertSame(0, $this->availability->left($this->item));
    }

    public function testOnlyUnexpiredHoldsWaitForPayment(): void
    {
        $now = new \DateTimeImmutable(self::NOW);
        $this->availability->reserve($this->item, 1, 'unpaid', $now->modify('+30 minutes'));
        $this->availability->reserve($this->item, 1, 'paid', $now->modify('+30 minutes'));
        $this->availability->confirm('paid');

        self::assertSame([
            'form:form' => 1,
        ], $this->reservations->waitingByItem('form:form', $now->modify('+29 minutes')));
        self::assertSame([], $this->reservations->waitingByItem('form:form', $now->modify('+30 minutes')));
        self::assertSame([], $this->reservations->waitingByItem('form:other', $now));
    }

    public function testAPaymentAfterItsHoldLapsedWithTheFormFullCompletesOverTheLimit(): void
    {
        $this->availability->reserve($this->item, 1, 'unpaid', new \DateTimeImmutable(self::NOW)->modify('+30 minutes'));
        $this->clock->sleep(31 * 60);
        $this->em->persist(\Yiggle\Hive\Tests\Support\Submission\Submissions::make($this->form(), 'other', data: [], status: SubmissionStatus::Completed));
        $this->em->flush();

        $this->availability->confirm('unpaid');

        self::assertSame([
            'unpaid' => 1,
        ], $this->reservations->overLimitBySubmission(['paid', 'unpaid', 'other']));
        self::assertSame(0, $this->availability->left($this->item));
    }

    public function testAPaymentAfterItsHoldLapsedWithPlacesLeftIsNotOverTheLimit(): void
    {
        $this->availability->reserve($this->item, 1, 'unpaid', new \DateTimeImmutable(self::NOW)->modify('+30 minutes'));
        $this->clock->sleep(31 * 60);

        $this->availability->confirm('unpaid');

        self::assertSame([], $this->reservations->overLimitBySubmission(['unpaid']));
    }

    private function form(): Form
    {
        $form = $this->em->find(Form::class, 'form');
        self::assertNotNull($form);

        return $form;
    }
}
