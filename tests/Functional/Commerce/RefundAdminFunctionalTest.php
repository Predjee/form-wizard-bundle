<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use PHPUnit\Framework\Attributes\DataProvider;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderState;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund;
use Yiggle\FormWizardBundle\Form\Domain\Model\AvailabilitySettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\ItemReference;
use Yiggle\FormWizardBundle\Submission\Domain\Model\Reservation;
use Yiggle\FormWizardBundle\Submission\Domain\Model\ReservationState;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestSecurityChecker;

/**
 * FW-990b: the refund dialog's endpoints. The preview changes nothing, the refund works out the amount itself, the
 * same dialog refunds once, and the pane offers *Refund money…* only to an editor who may refund.
 */
final class RefundAdminFunctionalTest extends FunctionalTestCase
{
    use PaidRefundSubmission;

    private const string ENDPOINT = '/admin/api/fw/submissions/refund-submission/refund';

    protected function setUp(): void
    {
        parent::setUp();
        // The in-memory database lives as long as the kernel, and the tests make several requests.
        $this->client->disableReboot();
    }

    public function testTheDialogListsTheItemsAndWhatHappensAfterwards(): void
    {
        $this->paidSubmission();

        $options = $this->request('GET', self::ENDPOINT);

        self::assertResponseIsSuccessful();
        self::assertSame('EUR', $options['currency']);
        self::assertSame([[
            'key' => 0,
            'label' => 'Ticket',
            'quantity' => 2,
            'left' => 2,
        ], [
            'key' => 1,
            'label' => 'Book',
            'quantity' => 1,
            'left' => 1,
        ]], $options['lines']);
        self::assertSame([
            'creditNote' => true,
            'mail' => true,
        ], $options['consequences']);
    }

    public function testThePreviewWorksOutTheAmountWithoutRefunding(): void
    {
        $this->paidSubmission();

        $one = $this->request('GET', self::ENDPOINT . '/preview?quantities[0]=1');
        self::assertResponseIsSuccessful();
        $all = $this->request('GET', self::ENDPOINT . '/preview');

        self::assertSame(900, $one['amount']);
        self::assertFalse($one['completesOrder']);
        self::assertStringContainsString('9.00', $one['sentence']);
        self::assertSame(2800, $all['amount']);
        self::assertTrue($all['completesOrder']);
        self::assertSame([], $this->em->getRepository(Refund::class)->findAll());
        self::assertSame(OrderState::Paid, $this->order()->getState());
    }

    public function testAPreviewOfMoreThanIsLeftIsRefusedInWords(): void
    {
        $this->paidSubmission();

        $data = $this->request('GET', self::ENDPOINT . '/preview?quantities[0]=3');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('That is more than is left to refund.', $data['message']);
    }

    public function testTheRefundTakesTheSelectionAndRefundsOncePerDialog(): void
    {
        $this->paidSubmission();
        $payload = [
            'quantities' => [
                '0' => 1,
            ],
            'idempotencyKey' => 'dialog-1',
            'amount' => 1,
        ];

        $first = $this->request('POST', self::ENDPOINT, $payload);
        self::assertResponseIsSuccessful();
        self::assertEmailCount(1);
        $again = $this->request('POST', self::ENDPOINT, $payload);

        self::assertSame('refunded', $first['status']);
        self::assertSame($first, $again);
        $refunds = $this->em->getRepository(Refund::class)->findAll();
        self::assertCount(1, $refunds);
        self::assertSame(900, $refunds[0]->getAmountCents());
        self::assertSame(OrderState::PartiallyRefunded, $this->order()->getState());
        self::assertCount(2, $this->documents());

        $options = $this->request('GET', self::ENDPOINT);
        self::assertSame([1, 1], array_column($options['lines'], 'left'));
    }

    public function testAFormWithoutPlacesOffersNoPlacesToRelease(): void
    {
        $this->paidSubmission();

        self::assertSame(0, $this->request('GET', self::ENDPOINT)['places']);
    }

    public function testTheRefundGivesThePlaceToSomeoneElseWhenAsked(): void
    {
        $this->paidSubmissionWithAPlace();
        self::assertSame(1, $this->request('GET', self::ENDPOINT)['places']);

        $this->request('POST', self::ENDPOINT, [
            'idempotencyKey' => 'dialog-places',
            'releasePlaces' => true,
        ]);

        self::assertResponseIsSuccessful();
        $refunds = $this->em->getRepository(Refund::class)->findAll();
        self::assertCount(1, $refunds);
        self::assertTrue($refunds[0]->releasesPlaces());
        self::assertSame(ReservationState::Released, $this->reservation()->getState());
        self::assertSame(0, $this->request('GET', self::ENDPOINT)['places']);
    }

    public function testTheRefundKeepsThePlaceUnlessAsked(): void
    {
        $this->paidSubmissionWithAPlace();

        $this->request('POST', self::ENDPOINT, [
            'quantities' => [
                '1' => 1,
            ],
            'idempotencyKey' => 'dialog-keep',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame(ReservationState::Confirmed, $this->reservation()->getState());
    }

    public function testTheChoiceToReleasePlacesIsAYesOrNo(): void
    {
        $this->paidSubmissionWithAPlace();

        $this->request('POST', self::ENDPOINT, [
            'idempotencyKey' => 'dialog-odd',
            'releasePlaces' => 'yes',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame([], $this->em->getRepository(Refund::class)->findAll());
    }

    public function testTheRefundNeedsAKeyFromTheDialog(): void
    {
        $this->paidSubmission();

        $this->request('POST', self::ENDPOINT, [
            'quantities' => null,
            'idempotencyKey' => 'provider:1',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame([], $this->em->getRepository(Refund::class)->findAll());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function endpoints(): iterable
    {
        yield 'options' => ['GET', self::ENDPOINT];
        yield 'preview' => ['GET', self::ENDPOINT . '/preview'];
        yield 'refund' => ['POST', self::ENDPOINT];
    }

    #[DataProvider('endpoints')]
    public function testEveryEndpointNeedsThePaymentEditPermission(string $method, string $uri): void
    {
        $this->paidSubmission();
        $this->securityChecker()->deny(CommerceAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT);

        $this->request($method, $uri, $method === 'POST' ? [
            'quantities' => null,
            'idempotencyKey' => 'dialog-1',
        ] : null);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame([], $this->em->getRepository(Refund::class)->findAll());
    }

    #[DataProvider('endpoints')]
    public function testEveryEndpointRespectsThePermissionsOfTheForm(string $method, string $uri): void
    {
        $this->paidSubmission();
        $this->securityChecker()->denyObject('refund-wizard');

        $this->request($method, $uri, $method === 'POST' ? [
            'quantities' => null,
            'idempotencyKey' => 'dialog-1',
        ] : null);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testThePaneOffersTheRefundOnlyWhileMoneyIsLeft(): void
    {
        $this->paidSubmission();

        self::assertSame([[
            'key' => 'refund',
            'endpoint' => self::ENDPOINT,
            'dialog' => 'refund',
        ]], $this->moneyActions());

        $this->request('POST', self::ENDPOINT, [
            'quantities' => null,
            'idempotencyKey' => 'dialog-1',
        ]);
        $money = $this->moneySection();

        self::assertSame([], $money['actions']);
        self::assertSame('€28.00', $money['refunded']);
        self::assertSame(['2 of 2 refunded', 'Refunded'], array_values(array_filter(array_column($money['lines'], 'refunded'))));
    }

    public function testThePaneHidesTheRefundFromAnEditorWhoMayNotRefund(): void
    {
        $this->paidSubmission();
        $this->securityChecker()->deny(CommerceAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT);

        self::assertSame([], $this->moneyActions());
    }

    /**
     * The paid submission on a form with a maximum, holding one place since before its payment.
     */
    private function paidSubmissionWithAPlace(): void
    {
        $this->paidSubmission();
        $form = $this->em->find(WizardForm::class, 'refund-wizard');
        $submission = $this->em->find(WizardSubmission::class, 'refund-submission');
        self::assertNotNull($form);
        self::assertNotNull($submission);
        $form->setAvailabilitySettings(new AvailabilitySettings(maxRegistrations: 10));
        $now = new \DateTimeImmutable();
        $reservation = new Reservation($submission, ItemReference::form('refund-wizard'), 1, $now->modify('+30 minutes'), $now);
        $reservation->confirm();
        $this->em->persist($reservation);
        $this->em->flush();
    }

    private function reservation(): Reservation
    {
        $reservation = $this->em->getRepository(Reservation::class)->findOneBy([]);
        self::assertInstanceOf(Reservation::class, $reservation);
        $this->em->refresh($reservation);

        return $reservation;
    }

    /**
     * @return list<array{key: mixed, endpoint: mixed, dialog: mixed}>
     */
    private function moneyActions(): array
    {
        return array_values(array_map(static fn (array $action): array => [
            'key' => $action['key'],
            'endpoint' => $action['endpoint'],
            'dialog' => $action['dialog'],
        ], $this->moneySection()['actions']));
    }

    /**
     * @return array<string, mixed>
     */
    private function moneySection(): array
    {
        $detail = $this->request('GET', '/admin/api/fw/submissions/refund-submission');
        self::assertResponseIsSuccessful();
        $money = array_column($detail['sections'], null, 'type')['money'] ?? null;
        self::assertIsArray($money);

        return $money;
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
        ], content: $payload !== null ? json_encode($payload, \JSON_THROW_ON_ERROR) : null);

        $content = (string) $this->client->getResponse()->getContent();
        $data = json_decode($content, true);

        return \is_array($data) ? $data : [];
    }

    private function securityChecker(): TestSecurityChecker
    {
        /** @var TestSecurityChecker $checker */
        $checker = static::getContainer()->get(TestSecurityChecker::class);

        return $checker;
    }
}
