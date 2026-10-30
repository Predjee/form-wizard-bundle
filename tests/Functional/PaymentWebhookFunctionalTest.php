<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional;

use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;
use Yiggle\FormWizardBundle\Tests\Payment\TestPaymentProvider;

final class PaymentWebhookFunctionalTest extends FunctionalTestCase
{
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
        self::assertSame(PaymentStatus::Completed, $submission->getStatus());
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
        self::assertSame(PaymentStatus::Completed, $submission->getStatus());
        $this->em->refresh($submission);
        self::assertSame(PaymentStatus::Completed, $submission->getStatus());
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
        $this->em->refresh($submission);
        self::assertSame(PaymentStatus::Completed, $submission->getStatus());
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
        $this->em->refresh($submission);
        self::assertSame(PaymentStatus::Refunded, $submission->getStatus());
    }

    private function createSubmission(): WizardSubmission
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('webhook-wizard');
        $wizard->setTitle('Webhook wizard');
        $submission = new WizardSubmission('webhook-submission');
        $submission->setForm($wizard);
        $submission->setProvider('test');
        $submission->setPaymentReference('tr_123');
        $submission->setStatus(PaymentStatus::Completed);
        $this->em->persist($wizard);
        $this->em->persist($submission);
        $this->em->flush();

        return $submission;
    }
}
