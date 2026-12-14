<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Ordering;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Ordering\Domain\Model\OrderState;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Payment\Application\PaymentStatusProcessor;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestSecurityChecker;

/**
 * A second payment of a paid registration: the inbox flags it and keeps it under *To do*, the pane offers to send it
 * back, and sending it back leaves the order and the payment it keeps alone.
 */
final class ExtraPaymentAdminFunctionalTest extends FunctionalTestCase
{
    use PaidRefundSubmission;

    private const string EXTRA_REFERENCE = 'fake_extra_test';

    private const string LIST = '/admin/api/hive/forms/refund-wizard/submissions';

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
    }

    public function testASecondPaymentIsFlaggedAndKeptUnderToDo(): void
    {
        $this->paidTwice();

        $row = $this->request('GET', self::LIST)['_embedded']['hive_submissions'][0];
        $toDo = $this->request('GET', self::LIST . '?chip=to_do');

        self::assertSame('paid_twice', $row['extraPayment']);
        self::assertSame(['refund-submission'], array_column($toDo['_embedded']['hive_submissions'], 'id'));
        self::assertSame(OrderState::Paid, $this->order()->getState());
    }

    public function testThePaneSendsTheExtraPaymentBackOncePerDialog(): void
    {
        $extra = $this->paidTwice();
        $endpoint = $this->sendBackEndpoint();

        $options = $this->request('GET', $endpoint);
        self::assertSame(2800, $options['amount']);
        self::assertSame('paid_twice', $options['kind']);

        $first = $this->request('POST', $endpoint, [
            'idempotencyKey' => 'extra-1',
        ]);
        self::assertResponseIsSuccessful();
        $again = $this->request('POST', $endpoint, [
            'idempotencyKey' => 'extra-1',
        ]);

        self::assertSame('refunded', $first['status']);
        self::assertSame($first, $again);
        $refunds = $this->em->getRepository(Refund::class)->findAll();
        self::assertCount(1, $refunds);
        self::assertTrue($refunds[0]->isOfExtraPayment());
        $this->em->clear();
        self::assertSame(PaymentStatus::Refunded, $this->em->find(SubmissionPayment::class, $extra->getId())?->getStatus());
        self::assertSame(OrderState::Paid, $this->order()->getState());
        self::assertCount(1, $this->documents());
        self::assertArrayNotHasKey('extraPayment', $this->request('GET', self::LIST)['_embedded']['hive_submissions'][0]);

        $this->request('POST', $endpoint, [
            'idempotencyKey' => 'extra-2',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testOnlyAnEditorWhoMayRefundSendsMoneyBack(): void
    {
        $this->paidTwice();
        $endpoint = $this->sendBackEndpoint();
        $this->securityChecker()->deny(PaymentAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT);

        $this->request('POST', $endpoint, [
            'idempotencyKey' => 'extra-1',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame([], $this->em->getRepository(Refund::class)->findAll());
    }

    private function paidTwice(): SubmissionPayment
    {
        $this->paidSubmission();
        $form = $this->em->find(Form::class, 'refund-wizard');
        self::assertInstanceOf(Form::class, $form);
        $form->followUpSubmissions(true);
        $submission = $this->em->find(Submission::class, 'refund-submission');
        self::assertInstanceOf(Submission::class, $submission);
        $extra = new SubmissionPayment($submission, 2800, 'EUR', FakePaymentProvider::ALIAS)->recordCheckout(self::EXTRA_REFERENCE);
        $this->em->persist($extra);
        $this->em->flush();

        $provider = self::getContainer()->get(FakePaymentProvider::class);
        self::assertInstanceOf(FakePaymentProvider::class, $provider);
        $provider->choose(self::EXTRA_REFERENCE, PaymentStatus::Completed);
        $processor = self::getContainer()->get(PaymentStatusProcessor::class);
        self::assertInstanceOf(PaymentStatusProcessor::class, $processor);
        $processor->processByTransactionId(FakePaymentProvider::ALIAS, self::EXTRA_REFERENCE);
        $this->em->flush();

        return $extra;
    }

    private function sendBackEndpoint(): string
    {
        $detail = $this->request('GET', '/admin/api/hive/submissions/refund-submission');
        self::assertResponseIsSuccessful();
        foreach ($detail['sections'] as $section) {
            foreach ($section['actions'] ?? [] as $action) {
                if (str_starts_with($action['key'], 'send_back_')) {
                    return $action['endpoint'];
                }
            }
        }
        self::fail('The pane offers no way to send the extra payment back.');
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
