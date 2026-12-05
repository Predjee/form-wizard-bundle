<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Submission\Infrastructure\Doctrine;

use Symfony\Component\Clock\MockClock;
use Yiggle\FormWizardBundle\Form\Domain\Model\AvailabilitySettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Availability\FormPlacesAvailability;
use Yiggle\FormWizardBundle\Submission\Application\Availability\ItemUnavailable;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;
use Yiggle\FormWizardBundle\Submission\Domain\Model\ItemReference;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\DoctrineCapacityCounter;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\ReservationRepository;
use Yiggle\FormWizardBundle\Tests\Integration\IntegrationTestCase;

/**
 * The bundle's availability on the database (FW-991): places are counted over the submissions as before, and a
 * released reservation takes its submission out of that count.
 */
final class ReservationsIntegrationTest extends IntegrationTestCase
{
    private const string NOW = '2026-06-01 12:00:00';

    private FormPlacesAvailability $availability;

    private ReservationRepository $reservations;

    private ItemReference $item;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $form = new WizardForm('form');
        $form->setTitle('Two places');
        $form->setAvailabilitySettings(new AvailabilitySettings(maxRegistrations: 2));
        $this->em->persist($form);
        foreach (['paid', 'unpaid'] as $uuid) {
            $this->em->persist(new WizardSubmission($uuid)->setForm($form)->setData([])->setStatus($uuid === 'paid' ? SubmissionStatus::Completed : SubmissionStatus::AwaitingPayment));
        }
        $this->em->flush();

        $clock = new MockClock(self::NOW);
        $this->reservations = new ReservationRepository($this->em);
        $container = self::getContainer();
        $forms = $container->get(WizardFormRepositoryInterface::class);
        $submissions = $container->get(WizardSubmissionRepositoryInterface::class);
        \assert($forms instanceof WizardFormRepositoryInterface && $submissions instanceof WizardSubmissionRepositoryInterface);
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
        $this->em->persist(new WizardSubmission('late')->setForm($this->form())->setData([])->setStatus(SubmissionStatus::AwaitingPayment));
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

    private function form(): WizardForm
    {
        $form = $this->em->find(WizardForm::class, 'form');
        self::assertNotNull($form);

        return $form;
    }
}
