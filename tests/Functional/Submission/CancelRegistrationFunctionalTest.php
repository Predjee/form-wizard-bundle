<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Mail\RegistrationMailType;
use Yiggle\Hive\Form\Domain\Mail\StatusMail;
use Yiggle\Hive\Form\Domain\Model\AvailabilitySettings;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Domain\Model\ItemReference;
use Yiggle\Hive\Submission\Domain\Model\Reservation;
use Yiggle\Hive\Submission\Domain\Model\ReservationState;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Shared\RecordingDomainEventCollector;

/**
 * An editor cancels a registration from the inbox: the record stays, places come free only when chosen and no money
 * is refunded.
 */
final class CancelRegistrationFunctionalTest extends FunctionalTestCase
{
    private const string ENDPOINT = '/admin/api/hive/submissions/registration/cancel';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
    }

    public function testAFreeRegistrationIsCancelledAndGivesItsPlaceAwayWhenChosen(): void
    {
        $this->registration();

        self::assertSame([
            'places' => 1,
            'waiting' => false,
            'paid' => false,
            'mail' => false,
        ], $this->request('GET', self::ENDPOINT));

        $this->request('POST', self::ENDPOINT, [
            'releasePlaces' => true,
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame(SubmissionStatus::Cancelled, $this->submission()->getStatus());
        self::assertSame(ReservationState::Released, $this->reservation()->getState());
        self::assertSame(10, $this->placesLeft());
        self::assertNull($this->submission()->getHandledAt());

        $activity = static::getContainer()->get(RecordingDomainEventCollector::class);
        self::assertInstanceOf(RecordingDomainEventCollector::class, $activity);
        self::assertContains(['cancelled', 'registration'], array_map(
            static fn (DomainEvent $event): array => [$event->getEventType(), $event->getResourceId()],
            $activity->collected,
        ));
    }

    public function testAPaidRegistrationKeepsItsPlaceUnlessAskedAndSaysNoMoneyIsRefunded(): void
    {
        $this->registration(totalMinor: 2500, mail: true);

        self::assertSame([
            'places' => 1,
            'waiting' => false,
            'paid' => true,
            'mail' => true,
        ], $this->request('GET', self::ENDPOINT));

        $this->request('POST', self::ENDPOINT, []);

        self::assertResponseIsSuccessful();
        self::assertSame(SubmissionStatus::Cancelled, $this->submission()->getStatus());
        self::assertSame(ReservationState::Confirmed, $this->reservation()->getState());
        self::assertSame(9, $this->placesLeft());
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne("SELECT COUNT(*) FROM hive_submission WHERE uuid = 'registration'"));
    }

    public function testTheDetailOffersCancellingOnlyOnce(): void
    {
        $this->registration();

        self::assertTrue($this->request('GET', '/admin/api/hive/submissions/registration')['cancellable']);

        $this->request('POST', self::ENDPOINT, []);

        self::assertFalse($this->request('GET', '/admin/api/hive/submissions/registration')['cancellable']);
        $this->request('POST', self::ENDPOINT, []);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
    }

    public function testTheChoiceToReleasePlacesIsAYesOrNo(): void
    {
        $this->registration();

        $this->request('POST', self::ENDPOINT, [
            'releasePlaces' => 'yes',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame(SubmissionStatus::Completed, $this->submission()->getStatus());
    }

    public function testTheCancelledChipListsCancelledRegistrations(): void
    {
        $this->registration();
        $this->request('POST', self::ENDPOINT, []);

        $list = $this->request('GET', '/admin/api/hive/forms/cancel-form/submissions?chip=cancelled');

        self::assertSame(['registration'], array_column($list['_embedded']['hive_submissions'], 'id'));
        self::assertSame(1, array_column($list['counts'], 'count', 'key')['cancelled']);
    }

    private function registration(?int $totalMinor = null, bool $mail = false): void
    {
        $form = new Form('cancel-form');
        $form->rename('Walk');
        $form->changeAvailability(new AvailabilitySettings(maxRegistrations: 10));
        $form->changeMailSettings($form->getMailSettings()->withStatusMail(RegistrationMailType::RegistrationCancelled, new StatusMail($mail)));
        $this->em->persist($form);
        $submission = new Submission($form, 'registration');
        if ($totalMinor !== null) {
            $submission->price($totalMinor, 'EUR');
        }
        $submission->complete();
        $this->em->persist($submission);
        $now = new \DateTimeImmutable();
        $reservation = new Reservation($submission, ItemReference::form('cancel-form'), 1, $now->modify('+30 minutes'), $now);
        $reservation->confirm();
        $this->em->persist($reservation);
        $this->em->flush();
        $this->em->clear();
    }

    private function placesLeft(): ?int
    {
        $capacity = static::getContainer()->get(CapacityService::class);
        self::assertInstanceOf(CapacityService::class, $capacity);

        return $capacity->left($this->submission()->getForm(), ItemReference::form('cancel-form'));
    }

    private function submission(): Submission
    {
        $this->em->clear();
        $submission = $this->em->find(Submission::class, 'registration');
        self::assertInstanceOf(Submission::class, $submission);

        return $submission;
    }

    private function reservation(): Reservation
    {
        $this->em->clear();
        $reservation = $this->em->getRepository(Reservation::class)->findOneBy([]);
        self::assertInstanceOf(Reservation::class, $reservation);

        return $reservation;
    }

    /**
     * @param array<string, mixed>|null $payload
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $uri, ?array $payload = null): array
    {
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: $payload === null ? null : json_encode($payload, \JSON_THROW_ON_ERROR));

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) ? $data : [];
    }
}
