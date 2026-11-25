<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\PaymentLookup;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Payment\TestPaymentProvider;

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

    private function createSubmission(): WizardSubmission
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('webhook-wizard');
        $wizard->setTitle('Webhook wizard');
        $submission = new WizardSubmission('webhook-submission');
        $submission->setForm($wizard);
        $submission->setStatus(SubmissionStatus::Completed);
        $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test')->setProviderReference('tr_123');
        $payment->transitionTo(PaymentStatus::Completed);
        $this->em->persist($payment);
        $this->em->persist($wizard);
        $this->em->persist($submission);
        $this->em->flush();

        return $submission;
    }

    private function payment(WizardSubmission $submission): SubmissionPayment
    {
        $payment = $this->payments()->latestOf($submission);
        self::assertNotNull($payment);

        return $payment;
    }
}
