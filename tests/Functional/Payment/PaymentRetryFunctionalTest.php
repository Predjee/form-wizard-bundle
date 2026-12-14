<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Payment;

use Yiggle\Hive\Form\Domain\Mail\StatusMail;
use Yiggle\Hive\Form\Domain\Model\AvailabilitySettings;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Notification\Application\Mail\Port\SentMailLogInterface;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderLine;
use Yiggle\Hive\Ordering\Domain\Model\OrderLineKind;
use Yiggle\Hive\Payment\Application\PaymentRetryUrlGeneratorInterface;
use Yiggle\Hive\Payment\Domain\Mail\StatusMailType;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Payment\TestPaymentProvider;
use Yiggle\Hive\Tests\Support\Payment\PaymentLookup;

final class PaymentRetryFunctionalTest extends FunctionalTestCase
{
    use PaymentLookup;

    public function testLinkShowsAButtonAndOnlyPostingStartsThePayment(): void
    {
        $submission = $this->createSubmission(PaymentStatus::Cancelled);
        $url = $this->url($submission);

        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<!-- project override -->', (string) $this->client->getResponse()->getContent(), 'A project template under bundles/YiggleHiveBundle wins.');
        self::assertSelectorTextContains('main', '10.00');
        self::assertSame([], $this->provider()->startedSubmissions);

        $this->client->submit($crawler->selectButton('Pay')->form());
        self::assertResponseRedirects('https://payments.example/checkout', 303);
        self::assertSame([$submission->getUuid()], $this->provider()->startedSubmissions);
    }

    public function testRetryPageShowsTheOrderSummaryOfTheStoredOrder(): void
    {
        $submission = $this->createSubmission(PaymentStatus::Failed);
        $tax = new TaxDecision(TaxCategory::Standard, 210000, TaxJurisdiction::country('NL'), TaxScheme::Origin, taxName: 'vat');
        $this->em->persist(new Order($submission, 'EUR', [new OrderLine(0, OrderLineKind::Item, 'Ticket', 1, 1000, true, 826, 174, 1000, $tax)], new \DateTimeImmutable()));
        $this->em->flush();

        $this->client->request('GET', $this->url($submission));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main .hive-order-summary', 'Ticket');
        self::assertSelectorTextContains('main .hive-order-summary .hive-receipt-tax-included', 'Including €1.74 VAT (21%)');
        self::assertSelectorNotExists('main .hive-order-summary .hive-receipt-vat');
        self::assertSelectorTextContains('main .hive-order-summary .hive-receipt-total-value', '10.00');
        self::assertSelectorNotExists('main .hive-page-amount');
    }

    public function testLinkUsesTheHostOfTheFormPage(): void
    {
        self::assertStringStartsWith('http://localhost/_hive/pay/retry-submission?', $this->url($this->createSubmission(PaymentStatus::Failed)));
    }

    public function testPaidSubmissionCannotBePaidAgain(): void
    {
        $submission = $this->createSubmission(PaymentStatus::Completed);

        $this->client->request('POST', $this->url($submission), server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('button');
        self::assertSelectorTextContains('main', 'already been paid');
        self::assertSame([], $this->provider()->startedSubmissions);
    }

    public function testPostFromAnotherSiteIsRefused(): void
    {
        $submission = $this->createSubmission(PaymentStatus::Failed);

        // Without origin first: the browser sends the previous page as Referer on later requests.
        $this->client->request('POST', $this->url($submission));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', $this->url($submission), server: [
            'HTTP_ORIGIN' => 'https://evil.example',
        ]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->provider()->startedSubmissions);
    }

    public function testUnsignedOrTamperedLinksAreNotFound(): void
    {
        $submission = $this->createSubmission(PaymentStatus::Failed);
        $this->expectLoggedErrors('/NotFoundHttpException/', '/NotFoundHttpException/');

        $this->client->request('GET', '/_hive/pay/' . $submission->getUuid());
        self::assertResponseStatusCodeSame(404);

        $this->client->request('POST', str_replace('retry-submission', 'other-submission', $this->url($submission)));
        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->provider()->startedSubmissions);
    }

    public function testFailedPaymentRetriedAndPaidKeepsBothAttemptsAndCompletesTheSubmission(): void
    {
        $submission = $this->createSubmission(PaymentStatus::Failed);

        $this->client->request('POST', $this->url($submission), server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);
        self::assertResponseRedirects('https://payments.example/checkout', 303);

        $this->provider()->status = PaymentStatus::Completed;
        $this->client->request('POST', '/_hive/webhook/test', [
            'id' => 'transaction-1',
        ]);
        self::assertResponseIsSuccessful();

        $this->em->clear();
        $stored = $this->em->find(Submission::class, $submission->getUuid());
        self::assertNotNull($stored);
        self::assertSame(SubmissionStatus::Completed, $stored->getStatus());
        self::assertNotNull($stored->getCompletedAt());
        self::assertSame(
            [['transaction-original', PaymentStatus::Failed], ['transaction-1', PaymentStatus::Completed]],
            array_map(static fn (SubmissionPaymentInterface $payment): array => [$payment->getProviderReference(), $payment->getStatus()], $this->payments()->paymentsOf($stored)),
        );
    }

    public function testARetryAfterTheLastPlaceWasTakenSaysItSoldOut(): void
    {
        $submission = $this->createSubmission(PaymentStatus::Failed);
        $hiveForm = $submission->getForm();
        $hiveForm->changeAvailability(new AvailabilitySettings(maxRegistrations: 1));
        $this->em->persist(\Yiggle\Hive\Tests\Support\Submission\Submissions::make($hiveForm, 'other-visitor', data: [], status: SubmissionStatus::Completed));
        $this->em->flush();

        $this->client->request('POST', $this->url($submission), server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main [role="alert"]', 'Nothing has been charged');
        self::assertSelectorNotExists('main button');
        self::assertSame([], $this->provider()->startedSubmissions);
    }

    public function testRestartingThePaymentQueuesNoEarlyReminder(): void
    {
        $submission = $this->createSubmission(PaymentStatus::Failed);
        $submission->getForm()->changeMailSettings($submission->getForm()->getMailSettings()->withStatusMail(StatusMailType::PaymentReminder, new StatusMail(true, afterHours: 2)));
        $this->em->flush();

        $this->client->request('POST', $this->url($submission), server: [
            'HTTP_ORIGIN' => 'http://localhost',
        ]);

        self::assertResponseRedirects('https://payments.example/checkout', 303);
        self::assertTrue($this->log()->claim($submission, StatusMailType::PaymentReminder->value));
    }

    public function testNotificationLogAllowsEachTypeOnce(): void
    {
        $submission = $this->createSubmission(PaymentStatus::Failed);
        $log = $this->log();

        self::assertTrue($log->claim($submission, 'payment_failed'));
        self::assertFalse($log->claim($submission, 'payment_failed'));
        self::assertTrue($log->claim($submission, 'confirmation'));

        $log->release($submission, 'payment_failed');
        self::assertTrue($log->claim($submission, 'payment_failed'));
    }

    private function url(Submission $submission): string
    {
        $generator = self::getContainer()->get(PaymentRetryUrlGeneratorInterface::class);
        self::assertInstanceOf(PaymentRetryUrlGeneratorInterface::class, $generator);
        $url = $generator->generate($submission);
        self::assertIsString($url);

        return $url;
    }

    private function log(): SentMailLogInterface
    {
        $log = self::getContainer()->get(SentMailLogInterface::class);
        self::assertInstanceOf(SentMailLogInterface::class, $log);

        return $log;
    }

    private function provider(): TestPaymentProvider
    {
        $provider = self::getContainer()->get(TestPaymentProvider::class);
        self::assertInstanceOf(TestPaymentProvider::class, $provider);

        return $provider;
    }

    private function createSubmission(PaymentStatus $status): Submission
    {
        $this->client->disableReboot();
        $hiveForm = new Form('retry-wizard');
        $hiveForm->rename('Retry wizard');
        $this->em->persist(new FormPaymentSettings($hiveForm, new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: 'test')));
        $submission = new Submission($hiveForm, 'retry-submission');
        $submission->price(1000, 'EUR');
        $submission->returnTo('http://localhost/test-wizard/retry-wizard');
        $status === PaymentStatus::Completed ? $submission->complete() : $submission->awaitPayment();
        $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test')->recordCheckout('transaction-original');
        $payment->transitionTo($status);
        $this->em->persist($payment);
        $this->em->persist($hiveForm);
        $this->em->persist($submission);
        $this->em->flush();

        return $submission;
    }
}
