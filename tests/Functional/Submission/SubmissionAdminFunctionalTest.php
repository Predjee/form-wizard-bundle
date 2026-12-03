<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Mail\Domain\Model\SentMail;
use Yiggle\FormWizardBundle\Submission\Domain\Model\BaseWizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

final class SubmissionAdminFunctionalTest extends FunctionalTestCase
{
    public function testListShowsNewestFirstWithEmailAndConfirmationStatus(): void
    {
        $this->client->disableReboot();
        $this->createForm();

        $this->client->request('GET', '/admin/api/fw/forms/walk/submissions?page=1&limit=2');

        self::assertResponseIsSuccessful();
        $data = $this->json();
        self::assertSame(3, $data['total']);
        self::assertSame(2, $data['pages']);
        $rows = $data['_embedded']['fw_submissions'];
        self::assertSame(['open', 'unsent'], array_column($rows, 'id'));
        self::assertSame('open@example.test', $rows[0]['email']);
        self::assertSame('€ 10,00', $rows[0]['total']);
        self::assertSame('Not paid', $rows[0]['confirmation']);
        self::assertSame('Not sent yet', $rows[1]['confirmation']);

        $this->client->request('GET', '/admin/api/fw/forms/walk/submissions?page=2&limit=2');
        $rows = $this->json()['_embedded']['fw_submissions'];
        self::assertSame(['sent'], array_column($rows, 'id'));
        self::assertStringStartsWith('Sent ', (string) $rows[0]['confirmation']);
    }

    public function testSearchMatchesAnAnswer(): void
    {
        $this->createForm();

        $this->client->request('GET', '/admin/api/fw/forms/walk/submissions?search=unsent%40example');

        self::assertSame(['unsent'], array_column($this->json()['_embedded']['fw_submissions'], 'id'));
    }

    public function testNeverSentConfirmationSendsAllMailsOnce(): void
    {
        $this->client->disableReboot();
        $this->createForm();

        $this->client->request('POST', '/admin/api/fw/submissions/unsent/resend-confirmation');

        self::assertResponseIsSuccessful();
        self::assertSame('sent_all', $this->json()['result']);
        self::assertEmailCount(2);
        $logged = $this->em->getRepository(SentMail::class)->findBy([
            'submission' => 'unsent',
        ]);
        self::assertEqualsCanonicalizing(['admin_notification', 'confirmation'], array_map(static fn (SentMail $mail): string => $mail->getType(), $logged));
        foreach ($logged as $mail) {
            self::assertNotNull($mail->getSentAt());
        }
    }

    public function testSentConfirmationGoesToTheCustomerOnly(): void
    {
        $this->client->disableReboot();
        $this->createForm();

        $this->client->request('POST', '/admin/api/fw/submissions/sent/resend-confirmation');

        self::assertResponseIsSuccessful();
        self::assertSame('sent_to_customer', $this->json()['result']);
        self::assertEmailCount(1);
        $message = self::getMailerMessage();
        self::assertNotNull($message);
        self::assertEmailAddressContains($message, 'To', 'sent@example.test');
    }

    public function testUnpaidSubmissionIsRefused(): void
    {
        $this->client->disableReboot();
        $this->createForm();

        $this->client->request('POST', '/admin/api/fw/submissions/open/resend-confirmation');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('not_finished', $this->json()['result']);
        self::assertEmailCount(0);
    }

    private function createForm(): void
    {
        $form = new WizardForm('walk');
        $form->setTitle('Walk');
        $form->setMailSettings($form->getMailSettings()->withFromEmail('office@example.test'));
        $form->setMailSettings($form->getMailSettings()->withCustomerEmailToField('email'));
        $form->setMailSettings($form->getMailSettings()->withReceivers([[
            'type' => 'receiver',
            'email' => 'team@example.test',
        ]]));

        $step = new WizardStep('contact');
        $form->addStep($step);
        $field = new WizardField('email-field');
        $field->setName('email');
        $field->setLabel('Email');
        $field->setType('email');
        $step->addStepField(new WizardStepField($step, $field));

        $this->em->persist($field);
        $this->em->persist($form);

        $sent = $this->submission($form, 'sent', SubmissionStatus::Completed, '-2 days');
        $this->submission($form, 'unsent', SubmissionStatus::Completed, '-1 day');
        $this->submission($form, 'open', SubmissionStatus::AwaitingPayment, 'now');
        $this->em->persist(new SentMail($sent, 'admin_notification'));
        $this->em->persist(new SentMail($sent, 'confirmation'));

        $this->em->flush();
    }

    private function submission(WizardForm $form, string $uuid, SubmissionStatus $status, string $created): WizardSubmission
    {
        $submission = new WizardSubmission($uuid);
        $submission->setForm($form);
        $submission->setStatus($status);
        $submission->setTotalAmountCents(1000);
        $submission->setData([
            'contact' => [
                'email' => $uuid . '@example.test',
            ],
        ]);
        new \ReflectionProperty(BaseWizardSubmission::class, 'createdAt')->setValue($submission, new \DateTimeImmutable($created));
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
