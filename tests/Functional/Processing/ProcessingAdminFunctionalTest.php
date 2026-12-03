<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Processing;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Mail\Domain\Model\SentMail;
use Yiggle\FormWizardBundle\Submission\Domain\Model\BaseWizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

final class ProcessingAdminFunctionalTest extends FunctionalTestCase
{
    public function testOverviewReportsSignalsAndThroughput(): void
    {
        $this->createSubmissions();

        $this->client->request('GET', '/admin/api/fw/processing');

        self::assertResponseIsSuccessful();
        $data = $this->json();
        $signals = [];
        foreach ($data['signals'] as $signal) {
            $signals[$signal['key']] = [$signal['status'], $signal['count']];
        }

        self::assertSame(['warning', 2], $signals['unconfirmed']);
        self::assertSame(['warning', 1], $signals['open_payments']);
        self::assertSame(['async', 'failed'], array_values($data['transports']));
        self::assertSame('week', $data['throughput'][1]['period']);
        self::assertSame(6, $data['throughput'][1]['registrations']);
        self::assertSame(5, $data['throughput'][1]['paid']);
        self::assertSame(2, $data['throughput'][1]['mails']['confirmation']);
    }

    public function testUnconfirmedListsOldFinishedSubmissionsWithAMailNotSentOrLeftBehindByACrash(): void
    {
        $this->createSubmissions();

        $this->client->request('GET', '/admin/api/fw/processing/unconfirmed');

        self::assertResponseIsSuccessful();
        $data = $this->json();
        self::assertSame(2, $data['total']);
        self::assertSame(['unconfirmed', 'crashed'], array_column($data['_embedded']['fw_unconfirmed_submissions'], 'id'));
        self::assertSame('Walk', $data['_embedded']['fw_unconfirmed_submissions'][0]['form']);
        self::assertArrayNotHasKey('email', $data['_embedded']['fw_unconfirmed_submissions'][0]);
    }

    public function testUnknownFailedMessageIsNotFound(): void
    {
        $this->expectOutputRegex('/NotFoundHttpException/');
        $this->client->request('POST', '/admin/api/fw/processing/failed-messages/unknown/retry');

        self::assertResponseStatusCodeSame(404);
    }

    private function createSubmissions(): void
    {
        $form = new WizardForm('processing-form');
        $form->setTitle('Walk');
        $this->em->persist($form);

        $confirmed = $this->submission($form, 'confirmed', SubmissionStatus::Completed, '-1 hour');
        $this->em->persist(new SentMail($confirmed, 'admin_notification'));
        $this->em->persist(new SentMail($confirmed, 'confirmation'));
        $sending = $this->submission($form, 'sending', SubmissionStatus::Completed, '-1 hour');
        $this->em->persist(new SentMail($sending, 'admin_notification'));
        $this->em->persist(new SentMail($sending, 'confirmation', new \DateTimeImmutable('-2 minutes'), false));
        $crashed = $this->submission($form, 'crashed', SubmissionStatus::Completed, '-50 minutes');
        $this->em->persist(new SentMail($crashed, 'admin_notification', new \DateTimeImmutable('-40 minutes'), false));
        $this->em->persist(new SentMail($crashed, 'confirmation'));
        $this->submission($form, 'unconfirmed', SubmissionStatus::Completed, '-1 hour');
        $this->submission($form, 'just-paid', SubmissionStatus::Completed, '-2 minutes');
        $this->submission($form, 'open', SubmissionStatus::AwaitingPayment, '-3 hours', 'tr_open');

        $this->em->flush();
    }

    private function submission(WizardForm $form, string $uuid, SubmissionStatus $status, string $age, ?string $paymentReference = null): WizardSubmission
    {
        $submission = new WizardSubmission($uuid);
        $submission->setForm($form);
        $submission->setStatus($status);
        new \ReflectionProperty(BaseWizardSubmission::class, 'createdAt')->setValue($submission, new \DateTimeImmutable($age));
        if ($paymentReference !== null) {
            $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test');
            $payment->setProviderReference($paymentReference);
            new \ReflectionProperty(SubmissionPayment::class, 'createdAt')->setValue($payment, new \DateTimeImmutable($age));
            $this->em->persist($payment);
        }
        $this->em->persist($submission);

        return $submission;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($data);

        return $data;
    }
}
