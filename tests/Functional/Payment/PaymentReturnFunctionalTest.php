<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Payment;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Payment\TestPaymentProvider;
use Yiggle\Hive\Tests\Support\Payment\PaymentLookup;

final class PaymentReturnFunctionalTest extends FunctionalTestCase
{
    use PaymentLookup;

    #[DataProvider('statuses')]
    public function testReturnUsesProviderStatus(PaymentStatus $status, string $title, bool $retry): void
    {
        $submission = $this->createSubmission();
        $provider = $this->provider();
        $provider->status = $status;

        $this->client->request('GET', $this->returnUrl($submission));
        self::assertResponseRedirects('http://localhost/test-wizard/payment-wizard');
        $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h2', $title);
        self::assertSelectorCount($retry ? 1 : 0, 'button[name="hive_retry"]');
        self::assertSame($status, $this->payments()->latestOf($submission)?->getStatus());
        // Only a completed payment completes the submission; a refund seen before "paid" sends no confirmation.
        self::assertSame($status === PaymentStatus::Completed ? SubmissionStatus::Completed : SubmissionStatus::AwaitingPayment, $submission->getStatus());
    }

    /**
     * @return iterable<string, array{PaymentStatus, string, bool}>
     */
    public static function statuses(): iterable
    {
        yield 'paid' => [PaymentStatus::Completed, 'Thank you', false];
        yield 'open' => [PaymentStatus::Open, 'Your payment is being processed', false];
        yield 'pending' => [PaymentStatus::Pending, 'Your payment is being processed', false];
        yield 'cancelled' => [PaymentStatus::Cancelled, 'Payment unsuccessful', true];
        yield 'failed' => [PaymentStatus::Failed, 'Payment unsuccessful', true];
        yield 'expired' => [PaymentStatus::Expired, 'Payment unsuccessful', true];
        yield 'refunded' => [PaymentStatus::Refunded, 'Payment refunded', false];
    }

    public function testRetryStartsAnotherPaymentForTheSameSubmission(): void
    {
        $submission = $this->createSubmission();
        $provider = $this->provider();
        $provider->status = PaymentStatus::Cancelled;
        $this->client->request('GET', $this->returnUrl($submission));
        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Retry payment')->form());

        self::assertResponseRedirects('https://payments.example/checkout');
        self::assertSame([$submission->getUuid()], $provider->startedSubmissions);
        self::assertSame(1, $this->em->getRepository(Submission::class)->count([]));
    }

    public function testRetryRejectsInvalidToken(): void
    {
        $submission = $this->createSubmission();
        $provider = $this->provider();
        $provider->status = PaymentStatus::Cancelled;
        $this->client->request('GET', $this->returnUrl($submission));
        $this->client->followRedirect();
        $this->client->request('POST', '/test-wizard/payment-wizard', [
            'hive_retry' => '1',
            '_token' => 'invalid',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $provider->startedSubmissions);
    }

    public function testProviderOutageShowsProcessingAndRefreshChecksAgain(): void
    {
        $submission = $this->createSubmission();
        $provider = $this->provider();
        $this->expectOutputString('[error] Could not refresh payment status.' . PHP_EOL);
        $provider->failFetch = true;
        $this->client->request('GET', $this->returnUrl($submission));
        $this->client->followRedirect();
        self::assertSelectorTextContains('h2', 'Your payment is being processed');
        self::assertSelectorNotExists('button[name="hive_retry"]');

        $provider->failFetch = false;
        $provider->status = PaymentStatus::Completed;
        $this->client->reload();
        self::assertSelectorTextContains('h2', 'Thank you');
    }

    public function testUnsignedStatusCannotDisplaySuccess(): void
    {
        $this->createSubmission();
        $this->client->request('GET', '/test-wizard/payment-wizard?hive_status=success&hive_form_id=payment-wizard');
        self::assertSelectorExists('button[name$="[finish]"]');
        self::assertSelectorNotExists('.hive-success');
    }

    public function testPaymentInitiationFailureShowsErrorAndCanBeRetried(): void
    {
        $existing = $this->createSubmission();
        $this->em->remove($existing);
        $this->em->flush();
        $provider = $this->provider();
        $provider->failStart = true;
        $crawler = $this->client->request('GET', '/test-wizard/payment-wizard');
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[contact][name]' => 'Ada',
        ]));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h2', 'Payment unsuccessful');
        $submissions = $this->em->getRepository(Submission::class)->findAll();
        self::assertCount(1, $submissions);
        self::assertSame(SubmissionStatus::AwaitingPayment, $submissions[0]->getStatus());
        self::assertSame(PaymentStatus::Failed, $this->payments()->latestOf($submissions[0])?->getStatus());

        $provider->failStart = false;
        $crawler = $this->client->getCrawler();
        $this->client->submit($crawler->selectButton('Retry payment')->form());
        self::assertResponseRedirects('https://payments.example/checkout');
        self::assertSame([$submissions[0]->getUuid(), $submissions[0]->getUuid()], $provider->startedSubmissions);
    }

    public function testCustomPaymentMessagesArePersistedAndEscaped(): void
    {
        $submission = $this->createSubmission();
        $hiveForm = $submission->getForm();
        $hiveForm->changeCompletionMessages($hiveForm->getCompletionMessages()->withPaymentPendingTitle('Checking payment'));
        $hiveForm->changeCompletionMessages($hiveForm->getCompletionMessages()->withPaymentPendingText('<script>alert(1)</script>'));
        $hiveForm->changeCompletionMessages($hiveForm->getCompletionMessages()->withPaymentFailedTitle('Please try again'));
        $hiveForm->changeCompletionMessages($hiveForm->getCompletionMessages()->withPaymentFailedText('Your submission is saved.'));
        $this->em->flush();
        $this->em->refresh($hiveForm);
        self::assertSame('Please try again', $hiveForm->getCompletionMessages()->getPaymentFailedTitle());
        self::assertSame('Your submission is saved.', $hiveForm->getCompletionMessages()->getPaymentFailedText());

        $this->client->request('GET', $this->returnUrl($submission));
        $this->client->followRedirect();
        self::assertSelectorTextContains('h2', 'Checking payment');
        self::assertSelectorTextContains('.hive-success-text', '<script>alert(1)</script>');
        self::assertSelectorNotExists('.hive-success script');
    }

    public function testTamperedSubmissionReferenceIsRejected(): void
    {
        $submission = $this->createSubmission();
        $url = str_replace('hive_submission=payment-submission', 'hive_submission=other-submission', $this->returnUrl($submission));
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.hive-success');
        self::assertSame(SubmissionStatus::AwaitingPayment, $submission->getStatus());
        self::assertSame(PaymentStatus::Open, $this->payments()->latestOf($submission)?->getStatus());
    }

    public function testRetryChecksWhetherPaymentHasAlreadyCompleted(): void
    {
        $submission = $this->createSubmission();
        $this->provider()->status = PaymentStatus::Cancelled;
        $this->client->request('GET', $this->returnUrl($submission));
        $crawler = $this->client->followRedirect();
        $form = $crawler->selectButton('Retry payment')->form();
        $this->provider()->status = PaymentStatus::Completed;
        $this->client->submit($form);
        self::assertSelectorTextContains('h2', 'Thank you');
        self::assertSame([], $this->provider()->startedSubmissions);
    }

    public function testFailedRetryKeepsTheExistingSubmissionAndErrorScreen(): void
    {
        $submission = $this->createSubmission();
        $provider = $this->provider();
        $provider->status = PaymentStatus::Expired;
        $provider->failStart = true;
        $this->client->request('GET', $this->returnUrl($submission));
        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Retry payment')->form());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h2', 'Payment unsuccessful');
        self::assertSame([$submission->getUuid()], $provider->startedSubmissions);
        $this->em->clear();
        $stored = $this->em->getRepository(Submission::class)->find($submission->getUuid());
        self::assertSame([PaymentStatus::Expired, PaymentStatus::Failed], array_map(static fn (SubmissionPaymentInterface $payment): PaymentStatus => $payment->getStatus(), $stored === null ? [] : $this->payments()->paymentsOf($stored)));
        self::assertSame(1, $this->em->getRepository(Submission::class)->count([]));
    }

    public function testStartingPaymentDoesNotMarkWizardAsCompleted(): void
    {
        $submission = $this->createSubmission();
        $submission->getForm()->showSummaryAfterSending(true);
        $this->em->remove($submission);
        $this->em->flush();
        $crawler = $this->client->request('GET', '/test-wizard/payment-wizard');
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[contact][name]' => 'Ada',
        ]));
        self::assertResponseRedirects('https://payments.example/checkout');

        $this->client->request('GET', '/test-wizard/payment-wizard');
        self::assertSelectorNotExists('.hive-success');
    }

    private function provider(): TestPaymentProvider
    {
        $provider = self::getContainer()->get(TestPaymentProvider::class);
        self::assertInstanceOf(TestPaymentProvider::class, $provider);

        return $provider;
    }

    private function createSubmission(): Submission
    {
        $this->client->disableReboot();
        $hiveForm = new Form('payment-wizard');
        $hiveForm->rename('Payment wizard');
        $this->em->persist(new FormPaymentSettings($hiveForm, new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: 'test', fixedAmount: '10.00')));
        $step = new Step('contact');
        $step->retitle('Contact');
        $hiveForm->addStep($step);
        $field = new Field('name');
        $field->rename('name');
        $field->relabel('Name');
        $field->changeType('text');
        $step->addStepField(new StepField($step, $field, 'contact-name'));
        $submission = new Submission($hiveForm, 'payment-submission');
        $submission->price(1000, 'EUR');
        $submission->awaitPayment();
        $this->em->persist(new SubmissionPayment($submission, 1000, 'EUR', 'test')->recordCheckout('transaction-original'));
        $this->em->persist($field);
        $this->em->persist($hiveForm);
        $this->em->persist($submission);
        $this->em->flush();

        return $submission;
    }

    private function returnUrl(Submission $submission): string
    {
        return new UriSigner('test', 'hive_sig')->sign('http://localhost/test-wizard/payment-wizard?' . http_build_query([
            'hive_submission' => $submission->getUuid(),
            'hive_form_id' => $submission->getForm()->getUuid(),
        ]), new \DateInterval('PT24H'));
    }
}
