<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\PaymentLookup;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Payment\TestPaymentProvider;

final class WizardPaymentReturnFunctionalTest extends FunctionalTestCase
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
        self::assertSelectorCount($retry ? 1 : 0, 'button[name="fw_retry"]');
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
        self::assertSame(1, $this->em->getRepository(WizardSubmission::class)->count([]));
    }

    public function testRetryRejectsInvalidToken(): void
    {
        $submission = $this->createSubmission();
        $provider = $this->provider();
        $provider->status = PaymentStatus::Cancelled;
        $this->client->request('GET', $this->returnUrl($submission));
        $this->client->followRedirect();
        $this->client->request('POST', '/test-wizard/payment-wizard', [
            'fw_retry' => '1',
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
        self::assertSelectorNotExists('button[name="fw_retry"]');

        $provider->failFetch = false;
        $provider->status = PaymentStatus::Completed;
        $this->client->reload();
        self::assertSelectorTextContains('h2', 'Thank you');
    }

    public function testUnsignedStatusCannotDisplaySuccess(): void
    {
        $this->createSubmission();
        $this->client->request('GET', '/test-wizard/payment-wizard?fw_status=success&fw_wizard_id=payment-wizard');
        self::assertSelectorExists('button[name$="[finish]"]');
        self::assertSelectorNotExists('.yw-success');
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
            'wizard_flow[contact][name]' => 'Ada',
        ]));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h2', 'Payment unsuccessful');
        $submissions = $this->em->getRepository(WizardSubmission::class)->findAll();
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
        $wizard = $submission->getForm();
        $wizard->setCompletionMessages($wizard->getCompletionMessages()->withPaymentPendingTitle('Checking payment'));
        $wizard->setCompletionMessages($wizard->getCompletionMessages()->withPaymentPendingText('<script>alert(1)</script>'));
        $wizard->setCompletionMessages($wizard->getCompletionMessages()->withPaymentFailedTitle('Please try again'));
        $wizard->setCompletionMessages($wizard->getCompletionMessages()->withPaymentFailedText('Your submission is saved.'));
        $this->em->flush();
        $this->em->refresh($wizard);
        self::assertSame('Please try again', $wizard->getCompletionMessages()->getPaymentFailedTitle());
        self::assertSame('Your submission is saved.', $wizard->getCompletionMessages()->getPaymentFailedText());

        $this->client->request('GET', $this->returnUrl($submission));
        $this->client->followRedirect();
        self::assertSelectorTextContains('h2', 'Checking payment');
        self::assertSelectorTextContains('.yw-success-text', '<script>alert(1)</script>');
        self::assertSelectorNotExists('.yw-success script');
    }

    public function testTamperedSubmissionReferenceIsRejected(): void
    {
        $submission = $this->createSubmission();
        $url = str_replace('fw_submission=payment-submission', 'fw_submission=other-submission', $this->returnUrl($submission));
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.yw-success');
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
        $stored = $this->em->getRepository(WizardSubmission::class)->find($submission->getUuid());
        self::assertSame([PaymentStatus::Expired, PaymentStatus::Failed], array_map(static fn (SubmissionPayment $payment): PaymentStatus => $payment->getStatus(), $stored === null ? [] : $this->payments()->paymentsOf($stored)));
        self::assertSame(1, $this->em->getRepository(WizardSubmission::class)->count([]));
    }

    public function testStartingPaymentDoesNotMarkWizardAsCompleted(): void
    {
        $submission = $this->createSubmission();
        $submission->getForm()->setShowSummary(true);
        $this->em->remove($submission);
        $this->em->flush();
        $crawler = $this->client->request('GET', '/test-wizard/payment-wizard');
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[contact][name]' => 'Ada',
        ]));
        self::assertResponseRedirects('https://payments.example/checkout');

        $this->client->request('GET', '/test-wizard/payment-wizard');
        self::assertSelectorNotExists('.yw-success');
    }

    private function provider(): TestPaymentProvider
    {
        $provider = self::getContainer()->get(TestPaymentProvider::class);
        self::assertInstanceOf(TestPaymentProvider::class, $provider);

        return $provider;
    }

    private function createSubmission(): WizardSubmission
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('payment-wizard');
        $wizard->setTitle('Payment wizard');
        $this->em->persist(new FormPaymentSettings($wizard, new PaymentSettings(paymentMode: PaymentMode::Required, paymentProvider: 'test', fixedAmount: '10.00')));
        $step = new WizardStep('contact');
        $step->setTitle('Contact');
        $wizard->addStep($step);
        $field = new WizardField('name');
        $field->setName('name');
        $field->setLabel('Name');
        $field->setType('text');
        $step->addStepField(new WizardStepField($step, $field, 'contact-name'));
        $submission = new WizardSubmission('payment-submission');
        $submission->setForm($wizard);
        $submission->setTotalAmountCents(1000);
        $submission->setStatus(SubmissionStatus::AwaitingPayment);
        $this->em->persist(new SubmissionPayment($submission, 1000, 'EUR', 'test')->setProviderReference('transaction-original'));
        $this->em->persist($field);
        $this->em->persist($wizard);
        $this->em->persist($submission);
        $this->em->flush();

        return $submission;
    }

    private function returnUrl(WizardSubmission $submission): string
    {
        return new UriSigner('test', 'fw_sig')->sign('http://localhost/test-wizard/payment-wizard?' . http_build_query([
            'fw_submission' => $submission->getUuid(),
            'fw_wizard_id' => $submission->getForm()->getUuid(),
        ]), new \DateInterval('PT24H'));
    }
}
