<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentRetryUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLine;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLineKind;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Mail\StatusMail;
use Yiggle\FormWizardBundle\Form\Domain\Model\AvailabilitySettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxDecision;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxScheme;
use Yiggle\FormWizardBundle\Mail\Application\Port\SentMailLogInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\PaymentLookup;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Payment\TestPaymentProvider;

final class PaymentRetryFunctionalTest extends FunctionalTestCase
{
    use PaymentLookup;

    public function testLinkShowsAButtonAndOnlyPostingStartsThePayment(): void
    {
        $submission = $this->createSubmission(PaymentStatus::Cancelled);
        $url = $this->url($submission);

        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<!-- project override -->', (string) $this->client->getResponse()->getContent(), 'A project template under bundles/YiggleFormWizardBundle wins.');
        self::assertSelectorTextContains('main', '10.00');
        self::assertSame([], $this->provider()->startedSubmissions);

        $this->client->submit($crawler->selectButton('Pay')->form());
        self::assertResponseRedirects('https://payments.example/checkout', 303);
        self::assertSame([$submission->getUuid()], $this->provider()->startedSubmissions);
    }

    public function testRetryPageShowsTheOrderSummaryOfTheStoredOrder(): void
    {
        $submission = $this->createSubmission(PaymentStatus::Failed);
        $tax = new TaxDecision(TaxCategory::Standard, 2100, 'NL', TaxScheme::Domestic);
        $this->em->persist(new Order($submission, 'EUR', [new OrderLine(0, OrderLineKind::Item, 'Ticket', 1, 1000, true, 826, 174, 1000, $tax)], new \DateTimeImmutable()));
        $this->em->flush();

        $this->client->request('GET', $this->url($submission));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main .yw-order-summary', 'Ticket');
        self::assertSelectorTextContains('main .yw-order-summary .yw-receipt-vat', 'VAT 21%');
        self::assertSelectorTextContains('main .yw-order-summary .yw-receipt-total-value', '10.00');
        self::assertSelectorNotExists('main .yw-page-amount');
    }

    public function testLinkUsesTheHostOfTheFormPage(): void
    {
        self::assertStringStartsWith('http://localhost/_wizard/pay/retry-submission?', $this->url($this->createSubmission(PaymentStatus::Failed)));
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
        $this->expectOutputRegex('/NotFoundHttpException/');

        $this->client->request('GET', '/_wizard/pay/' . $submission->getUuid());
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
        $this->client->request('POST', '/wizard/webhook/test', [
            'id' => 'transaction-1',
        ]);
        self::assertResponseIsSuccessful();

        $this->em->clear();
        $stored = $this->em->find(WizardSubmission::class, $submission->getUuid());
        self::assertNotNull($stored);
        self::assertSame(SubmissionStatus::Completed, $stored->getStatus());
        self::assertNotNull($stored->getCompletedAt());
        self::assertSame(
            [['transaction-original', PaymentStatus::Failed], ['transaction-1', PaymentStatus::Completed]],
            array_map(static fn (SubmissionPayment $payment): array => [$payment->getProviderReference(), $payment->getStatus()], $this->payments()->paymentsOf($stored)),
        );
    }

    public function testARetryAfterTheLastPlaceWasTakenSaysItSoldOut(): void
    {
        $submission = $this->createSubmission(PaymentStatus::Failed);
        $wizard = $submission->getForm();
        $wizard->setAvailabilitySettings(new AvailabilitySettings(maxRegistrations: 1));
        $this->em->persist(new WizardSubmission('other-visitor')->setForm($wizard)->setData([])->setStatus(SubmissionStatus::Completed));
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
        $submission->getForm()->setMailSettings($submission->getForm()->getMailSettings()->withStatusMail(StatusMailType::PaymentReminder, new StatusMail(true, afterHours: 2)));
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

    private function url(WizardSubmission $submission): string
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

    private function createSubmission(PaymentStatus $status): WizardSubmission
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('retry-wizard');
        $wizard->setTitle('Retry wizard');
        $this->em->persist(new FormPaymentSettings($wizard, new PaymentSettings(paymentMode: PaymentMode::Required, paymentProvider: 'test')));
        $submission = new WizardSubmission('retry-submission');
        $submission->setForm($wizard);
        $submission->setTotalAmountCents(1000);
        $submission->setStatus($status === PaymentStatus::Completed ? SubmissionStatus::Completed : SubmissionStatus::AwaitingPayment);
        $submission->setReturnUrl('http://localhost/test-wizard/retry-wizard');
        $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test')->setProviderReference('transaction-original');
        $payment->transitionTo($status);
        $this->em->persist($payment);
        $this->em->persist($wizard);
        $this->em->persist($submission);
        $this->em->flush();

        return $submission;
    }
}
