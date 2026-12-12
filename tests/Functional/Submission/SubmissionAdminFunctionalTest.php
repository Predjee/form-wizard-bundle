<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Notification\Domain\Model\SentMail;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class SubmissionAdminFunctionalTest extends FunctionalTestCase
{
    public function testListShowsNewestFirstWithEmailAndConfirmationStatus(): void
    {
        $this->client->disableReboot();
        $this->createForm();

        $this->client->request('GET', '/admin/api/hive/forms/walk/submissions?page=1&limit=2');

        self::assertResponseIsSuccessful();
        $data = $this->json();
        self::assertSame(3, $data['total']);
        self::assertSame(2, $data['pages']);
        $rows = $data['_embedded']['hive_submissions'];
        self::assertSame(['open', 'unsent'], array_column($rows, 'id'));
        self::assertSame('open@example.test', $rows[0]['email']);
        self::assertSame('€10.00', $rows[0]['total']);
        self::assertSame('Not paid', $rows[0]['confirmation']);
        self::assertSame('Not sent yet', $rows[1]['confirmation']);

        $this->client->request('GET', '/admin/api/hive/forms/walk/submissions?page=2&limit=2');
        $rows = $this->json()['_embedded']['hive_submissions'];
        self::assertSame(['sent'], array_column($rows, 'id'));
        self::assertStringStartsWith('Sent ', (string) $rows[0]['confirmation']);
    }

    public function testSearchMatchesAnAnswer(): void
    {
        $this->createForm();

        $this->client->request('GET', '/admin/api/hive/forms/walk/submissions?search=unsent%40example');

        self::assertSame(['unsent'], array_column($this->json()['_embedded']['hive_submissions'], 'id'));
    }

    public function testNeverSentConfirmationSendsAllMailsOnce(): void
    {
        $this->client->disableReboot();
        $this->createForm();

        $this->client->request('POST', '/admin/api/hive/submissions/unsent/resend-confirmation');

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

        $this->client->request('POST', '/admin/api/hive/submissions/sent/resend-confirmation');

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

        $this->client->request('POST', '/admin/api/hive/submissions/open/resend-confirmation');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('not_finished', $this->json()['result']);
        self::assertEmailCount(0);
    }

    private function createForm(): void
    {
        $form = new Form('walk');
        $form->rename('Walk');
        $form->changeMailSettings($form->getMailSettings()->withFromEmail('office@example.test'));
        $form->changeMailSettings($form->getMailSettings()->withCustomerEmailToField('email'));
        $form->changeMailSettings($form->getMailSettings()->withReceivers([[
            'type' => 'receiver',
            'email' => 'team@example.test',
        ]]));

        $step = new Step('contact');
        $form->addStep($step);
        $field = new Field('email-field');
        $field->rename('email');
        $field->relabel('Email');
        $field->changeType('email');
        $step->addStepField(new StepField($step, $field));

        $this->em->persist($field);
        $this->em->persist($form);

        $sent = $this->submission($form, 'sent', SubmissionStatus::Completed, '-2 days');
        $this->submission($form, 'unsent', SubmissionStatus::Completed, '-1 day');
        $this->submission($form, 'open', SubmissionStatus::AwaitingPayment, 'now');
        $this->em->persist(new SentMail($sent, 'admin_notification'));
        $this->em->persist(new SentMail($sent, 'confirmation'));

        $this->em->flush();
    }

    private function submission(Form $form, string $uuid, SubmissionStatus $status, string $created): Submission
    {
        $submission = new Submission($form, $uuid);
        $submission->recordAnswers([
            'contact' => [
                'email' => $uuid . '@example.test',
            ],
        ], SearchText::of($uuid . '@example.test'), AnswerKeys::none());
        $submission->price(1000, 'EUR');
        \Yiggle\Hive\Tests\Support\Submission\SubmissionStatuses::put($submission, $status);
        new \ReflectionProperty(Submission::class, 'createdAt')->setValue($submission, new \DateTimeImmutable($created));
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
