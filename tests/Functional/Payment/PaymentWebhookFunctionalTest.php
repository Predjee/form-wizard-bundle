<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Payment;

use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Payment\TestPaymentProvider;
use Yiggle\Hive\Tests\Support\Payment\PaymentLookup;

final class PaymentWebhookFunctionalTest extends FunctionalTestCase
{
    use PaymentLookup;

    public function testUnknownTransactionIsAcknowledgedWithEmptyBody(): void
    {
        $this->client->request('POST', '/wizard/webhook/test', [
            'id' => 'unknown',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame('', $this->client->getResponse()->getContent());
    }

    public function testProviderMismatchReturnsNotFoundWithoutUpdatingSubmission(): void
    {
        $submission = $this->createSubmission();
        $this->client->request('POST', '/wizard/webhook/other', [
            'id' => 'tr_123',
        ]);
        self::assertResponseStatusCodeSame(404);
        self::assertSame('', $this->client->getResponse()->getContent());
        self::assertSame(PaymentStatus::Completed, $this->payment($submission)->getStatus());
        self::assertSame(SubmissionStatus::Completed, $submission->getStatus());
    }

    public function testProviderOutageReturnsServerErrorAndPreservesCompletedStatus(): void
    {
        $submission = $this->createSubmission();
        $provider = self::getContainer()->get(TestPaymentProvider::class);
        self::assertInstanceOf(TestPaymentProvider::class, $provider);
        $provider->failFetch = true;
        $this->expectOutputString('[error] Payment webhook: Processing failed' . PHP_EOL);

        $this->client->request('POST', '/wizard/webhook/test', [
            'id' => 'tr_123',
        ]);
        self::assertResponseStatusCodeSame(500);
        $payment = $this->payment($submission);
        $this->em->refresh($payment);
        self::assertSame(PaymentStatus::Completed, $payment->getStatus());
    }

    public function testCompletedPaymentCannotBeDowngradedByWebhook(): void
    {
        $submission = $this->createSubmission();
        $provider = self::getContainer()->get(TestPaymentProvider::class);
        self::assertInstanceOf(TestPaymentProvider::class, $provider);
        $provider->status = PaymentStatus::Failed;

        $this->client->request('POST', '/wizard/webhook/test', [
            'id' => 'tr_123',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame('', $this->client->getResponse()->getContent());
        $payment = $this->payment($submission);
        $this->em->refresh($payment);
        self::assertSame(PaymentStatus::Completed, $payment->getStatus());
    }

    public function testExplicitRefundIsPersisted(): void
    {
        $submission = $this->createSubmission();
        $provider = self::getContainer()->get(TestPaymentProvider::class);
        self::assertInstanceOf(TestPaymentProvider::class, $provider);
        $provider->status = PaymentStatus::Refunded;

        $this->client->jsonRequest('POST', '/wizard/webhook/test', [
            'id' => 'tr_123',
        ]);
        self::assertResponseIsSuccessful();
        $payment = $this->payment($submission);
        $this->em->refresh($payment);
        self::assertSame(PaymentStatus::Refunded, $payment->getStatus());
        self::assertNotNull($payment->getRefundedAt());
        $this->em->refresh($submission);
        self::assertSame(SubmissionStatus::Completed, $submission->getStatus());
    }

    private function createSubmission(): Submission
    {
        $this->client->disableReboot();
        $wizard = new Form('webhook-wizard');
        $wizard->rename('Webhook wizard');
        $submission = new Submission($wizard, 'webhook-submission');
        $submission->complete();
        $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test')->recordCheckout('tr_123');
        $payment->transitionTo(PaymentStatus::Completed);
        $this->em->persist($payment);
        $this->em->persist($wizard);
        $this->em->persist($submission);
        $this->em->flush();

        return $submission;
    }

    private function payment(Submission $submission): SubmissionPaymentInterface
    {
        $payment = $this->payments()->latestOf($submission);
        self::assertNotNull($payment);

        return $payment;
    }
}
