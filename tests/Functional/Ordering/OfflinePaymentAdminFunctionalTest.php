<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Ordering;

use PHPUnit\Framework\Attributes\DataProvider;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderLine;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineKind;
use Yiggle\Hive\Ordering\Domain\Model\OrderState;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestSecurityChecker;
use Yiggle\Hive\Tests\Support\Ordering\InvoiceFixtures;

/**
 * *Mark as paid…* for a form paid in cash or by transfer: the order is paid once, on a day from the order up to
 * today, only when it is paid outside the site, and can be undone until an invoice follows. Until then it shows
 * under *Not yet paid* and *To do*.
 */
final class OfflinePaymentAdminFunctionalTest extends FunctionalTestCase
{
    private const string ENDPOINT = '/admin/api/hive/submissions/cash-submission/offline-payment';

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
    }

    public function testTheDialogOffersTheDaysFromTheOrderUpToToday(): void
    {
        $this->placedOrder();

        $options = $this->request('GET', self::ENDPOINT);

        self::assertResponseIsSuccessful();
        self::assertSame(1500, $options['amount']);
        self::assertSame(new \DateTimeImmutable('-2 days')->format('Y-m-d'), $options['placedOn']);
        self::assertSame(new \DateTimeImmutable()->format('Y-m-d'), $options['today']);
        self::assertSame([
            'invoice' => false,
        ], $options['consequences']);
    }

    public function testMarkingPaysTheOrderOnceEvenWhenSentTwice(): void
    {
        $this->placedOrder();
        $yesterday = new \DateTimeImmutable('-1 day')->format('Y-m-d');

        $this->request('POST', self::ENDPOINT, [
            'receivedOn' => $yesterday,
        ]);
        self::assertResponseIsSuccessful();
        $paidAt = $this->order()->getPaidAt();
        $this->request('POST', self::ENDPOINT, [
            'receivedOn' => new \DateTimeImmutable()->format('Y-m-d'),
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame(OrderState::Paid, $this->order()->getState());
        self::assertSame($yesterday, $paidAt?->format('Y-m-d'));
        self::assertEquals($paidAt, $this->order()->getPaidAt());
        self::assertSame([], $this->em->getRepository(Invoice::class)->findAll());
    }

    public function testAnOnlineOrderCannotBeMarked(): void
    {
        $this->placedOrder(PaymentMode::Online);

        $data = $this->request('POST', self::ENDPOINT, [
            'receivedOn' => new \DateTimeImmutable()->format('Y-m-d'),
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('Only an order paid in cash or by transfer can be marked as paid here.', $data['message']);
        self::assertSame(OrderState::Placed, $this->order()->getState());
    }

    public function testADayBeforeTheOrderOrAfterTodayIsRefused(): void
    {
        $this->placedOrder();

        foreach (['-3 days', '+1 day'] as $day) {
            $this->request('POST', self::ENDPOINT, [
                'receivedOn' => new \DateTimeImmutable($day)->format('Y-m-d'),
            ]);
            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->request('POST', self::ENDPOINT, [
            'receivedOn' => '14-12-2026',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame(OrderState::Placed, $this->order()->getState());
    }

    public function testAMarkedPaymentCanBeUndoneUntilAnInvoiceFollows(): void
    {
        $this->placedOrder();
        $this->request('POST', self::ENDPOINT, [
            'receivedOn' => new \DateTimeImmutable()->format('Y-m-d'),
        ]);

        $this->request('POST', self::ENDPOINT . '/undo');

        self::assertResponseIsSuccessful();
        self::assertSame(OrderState::Placed, $this->order()->getState());
        self::assertNull($this->order()->getPaidAt());
    }

    public function testAFormThatSendsInvoicesInvoicesTheMarkedPayment(): void
    {
        $this->placedOrder(invoiceMode: InvoiceMode::OnPayment);
        self::assertTrue($this->request('GET', self::ENDPOINT)['consequences']['invoice']);

        $this->request('POST', self::ENDPOINT, [
            'receivedOn' => new \DateTimeImmutable()->format('Y-m-d'),
            'sendInvoice' => false,
        ]);
        self::assertResponseIsSuccessful();
        $data = $this->request('POST', self::ENDPOINT . '/undo');

        self::assertCount(1, $this->em->getRepository(Invoice::class)->findAll());
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('An invoice has already been made for this payment, so it can no longer be undone.', $data['message']);
        self::assertSame(OrderState::Paid, $this->order()->getState());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function endpoints(): iterable
    {
        yield 'dialog' => ['GET', self::ENDPOINT];
        yield 'mark' => ['POST', self::ENDPOINT];
        yield 'undo' => ['POST', self::ENDPOINT . '/undo'];
    }

    #[DataProvider('endpoints')]
    public function testEveryEndpointNeedsTheEditPermissionOnSubmissions(string $method, string $uri): void
    {
        $this->placedOrder();
        $this->securityChecker()->deny(SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT);

        $this->request($method, $uri, [
            'receivedOn' => new \DateTimeImmutable()->format('Y-m-d'),
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame(OrderState::Placed, $this->order()->getState());
    }

    public function testThePaneOffersToMarkAsPaidAndThenToUndo(): void
    {
        $this->placedOrder();
        self::assertSame(['receive_payment'], $this->moneyActions());

        $this->request('POST', self::ENDPOINT, [
            'receivedOn' => new \DateTimeImmutable()->format('Y-m-d'),
        ]);

        self::assertSame(['undo_payment'], $this->moneyActions());
    }

    public function testAnUnpaidOrderStaysToDoEvenWhenMarkedHandled(): void
    {
        $this->placedOrder(handled: true);

        self::assertSame(['cash-submission'], $this->ids('not_paid'));
        self::assertSame(['cash-submission'], $this->ids('to_do'));

        $this->request('POST', self::ENDPOINT, [
            'receivedOn' => new \DateTimeImmutable()->format('Y-m-d'),
        ]);

        self::assertSame([], $this->ids('not_paid'));
        self::assertSame([], $this->ids('to_do'));
    }

    private function placedOrder(PaymentMode $mode = PaymentMode::Offline, InvoiceMode $invoiceMode = InvoiceMode::Off, bool $handled = false): void
    {
        $form = new Form('cash-walk');
        $form->rename('Walk')->followUpSubmissions(true);
        $submission = new Submission($form, 'cash-submission');
        $submission->complete();
        if ($handled) {
            $submission->markHandled(new \DateTimeImmutable());
        }
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->persist(new FormPaymentSettings($form, new PaymentSettings(
            $mode,
            $mode === PaymentMode::Online ? FakePaymentProvider::ALIAS : null,
            invoiceMode: $invoiceMode,
        )));
        $this->em->persist(new Order($submission, 'EUR', [
            new OrderLine(0, OrderLineKind::Item, 'Walk', 1, 1500, true, 1500, 0, 1500),
        ], new \DateTimeImmutable('-2 days')));
        $this->em->persist(InvoiceFixtures::completeShop());
        $this->em->flush();
    }

    private function order(): Order
    {
        $order = $this->em->getRepository(Order::class)->findOneBy([
            'submission' => 'cash-submission',
        ]);
        self::assertInstanceOf(Order::class, $order);
        $this->em->refresh($order);

        return $order;
    }

    /**
     * @return list<string>
     */
    private function moneyActions(): array
    {
        $detail = $this->request('GET', '/admin/api/hive/submissions/cash-submission');
        self::assertResponseIsSuccessful();
        $money = array_column($detail['sections'], null, 'type')['money'] ?? null;
        self::assertIsArray($money);

        return array_column($money['actions'], 'key');
    }

    /**
     * @return list<string>
     */
    private function ids(string $chip): array
    {
        $list = $this->request('GET', '/admin/api/hive/forms/cash-walk/submissions?chip=' . $chip);
        self::assertResponseIsSuccessful();

        return array_column($list['_embedded']['hive_submissions'], 'id');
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

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) ? $data : [];
    }

    private function securityChecker(): TestSecurityChecker
    {
        /** @var TestSecurityChecker $checker */
        $checker = static::getContainer()->get(TestSecurityChecker::class);

        return $checker;
    }
}
