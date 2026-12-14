<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class InboxListFunctionalTest extends FunctionalTestCase
{
    public function testTheListCountsEveryChip(): void
    {
        $this->createSubmissions();

        $this->client->request('GET', '/admin/api/hive/forms/inbox/submissions');

        self::assertResponseIsSuccessful();
        self::assertSame([
            'all' => 4,
            'to_do' => 3,
            'awaiting_payment' => 1,
            'refunded' => 1,
            'charged_back' => 0,
            'cancelled' => 0,
        ], $this->counts());
        self::assertSame(['Everything', 'To do', 'Awaiting payment', 'Refunded', 'Charged back', 'Cancelled'], array_column($this->json()['counts'], 'label'));
        self::assertFalse($this->json()['form']['published']);
    }

    public function testAChipFiltersTheRows(): void
    {
        $this->createSubmissions();

        $this->client->request('GET', '/admin/api/hive/forms/inbox/submissions?chip=refunded');
        self::assertSame(['refunded'], $this->ids());

        $this->client->request('GET', '/admin/api/hive/forms/inbox/submissions?chip=awaiting_payment');
        self::assertSame(['open'], $this->ids());

        $this->client->request('GET', '/admin/api/hive/forms/inbox/submissions?chip=to_do');
        self::assertSame(['open', 'refunded', 'new'], $this->ids());
    }

    public function testCountsFollowTheSearch(): void
    {
        $this->createSubmissions();

        $this->client->request('GET', '/admin/api/hive/forms/inbox/submissions?search=refunded%40example');

        self::assertSame(['refunded'], $this->ids());
        self::assertSame([
            'all' => 1,
            'to_do' => 1,
            'awaiting_payment' => 0,
            'refunded' => 1,
            'charged_back' => 0,
            'cancelled' => 0,
        ], $this->counts());
    }

    public function testTheSearchFindsAReferenceAsPeopleTypeIt(): void
    {
        $this->createSubmissions();
        $reference = $this->em->find(Submission::class, 'new')?->getReference() ?? self::fail('No submission "new".');

        foreach ([$reference, strtolower(str_replace('-', '', $reference))] as $typed) {
            $this->client->request('GET', '/admin/api/hive/forms/inbox/submissions?search=' . rawurlencode($typed));

            self::assertSame(['new'], $this->ids());
            self::assertSame($reference, $this->json()['_embedded']['hive_submissions'][0]['reference']);
        }
    }

    public function testAnUnknownChipShowsEverything(): void
    {
        $this->createSubmissions();

        $this->client->request('GET', '/admin/api/hive/forms/inbox/submissions?chip=gone');

        self::assertCount(4, $this->ids());
    }

    public function testRowsCarryTheAmountInMinor(): void
    {
        $this->createSubmissions();

        $this->client->request('GET', '/admin/api/hive/forms/inbox/submissions?chip=awaiting_payment');
        $row = $this->json()['_embedded']['hive_submissions'][0];

        self::assertSame(3500, $row['amount']);
        self::assertSame('EUR', $row['currency']);
        self::assertSame('awaiting_payment', $row['submissionStatus']);
    }

    public function testAnEmptyInboxNamesNoPagesWithoutReferences(): void
    {
        $this->client->disableReboot();
        $form = new Form('empty');
        $form->rename('Empty');
        $this->em->persist($form);
        $this->em->flush();

        $this->client->request('GET', '/admin/api/hive/forms/empty/submissions');

        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->json()['total']);
        self::assertSame([], $this->json()['form']['pages']);
    }

    public function testAFormWithoutFollowUpHasNoHandledState(): void
    {
        $this->client->disableReboot();
        $form = new Form('poll');
        $form->rename('Poll');
        $this->em->persist($form);
        $this->submission($form, 'vote', SubmissionStatus::Completed, '-1 hour');
        $this->em->flush();

        $this->client->request('GET', '/admin/api/hive/forms/poll/submissions?chip=to_do');
        self::assertResponseIsSuccessful();
        self::assertFalse($this->json()['form']['followUp']);
        self::assertSame(['all', 'cancelled'], array_keys($this->counts()));
        self::assertSame(['vote'], $this->ids());

        $this->client->request('GET', '/admin/api/hive/forms/poll/submissions?filter[handled]=false');
        self::assertResponseStatusCodeSame(400);

        $this->client->request('PUT', '/admin/api/hive/submissions/vote', server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: '{"handled":true}');
        self::assertResponseStatusCodeSame(422);
        $this->expectLoggedErrors('/BadRequestHttpException/', '/UnprocessableEntityHttpException/');
    }

    public function testRowsCarryTheNameFromTheNameFields(): void
    {
        $this->client->disableReboot();
        $form = new Form('named');
        $form->rename('Named');
        $step = new Step('contact');
        foreach ([
            'first' => 'first_name',
            'last' => 'last_name',
        ] as $name => $role) {
            $field = new Field($name);
            $field->rename($name);
            $field->changeType(CoreFieldType::TEXT);
            $field->configure([
                'role' => $role,
            ]);
            $step->addStepField(new StepField($step, $field));
        }
        $form->addStep($step);
        $this->em->persist($form);
        $submission = new Submission($form, 'anna');
        $submission->recordAnswers([
            'contact' => [
                'first' => 'Anna',
                'last' => 'de Vries',
            ],
        ], SearchText::none(), AnswerKeys::none());
        $this->em->persist($submission);
        $this->em->flush();

        $this->client->request('GET', '/admin/api/hive/forms/named/submissions');

        self::assertResponseIsSuccessful();
        $row = $this->json()['_embedded']['hive_submissions'][0];
        self::assertSame('Anna de Vries', $row['name']);
        self::assertSame('Anna de Vries', $row['title']);
    }

    private function createSubmissions(): void
    {
        $this->client->disableReboot();

        $form = new Form('inbox');
        $form->rename('Inbox')->followUpSubmissions(true);
        $form->unpublish();
        $this->em->persist($form);
        $this->em->persist(new FormPaymentSettings($form, new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: FakePaymentProvider::ALIAS, fixedAmount: '35.00')));

        $handled = $this->submission($form, 'handled', SubmissionStatus::Completed, '-4 hours');
        $handled->markHandled(new \DateTimeImmutable('-1 hour'));
        $this->submission($form, 'new', SubmissionStatus::Completed, '-3 hours');
        $refunded = $this->submission($form, 'refunded', SubmissionStatus::Completed, '-2 hours');
        $this->submission($form, 'open', SubmissionStatus::AwaitingPayment, '-1 hour');

        $payment = new SubmissionPayment($refunded, 3500, 'EUR', 'fake');
        $payment->transitionTo(PaymentStatus::Completed);
        $payment->transitionTo(PaymentStatus::Refunded);
        $this->em->persist($payment);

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
        $submission->price(3500, 'EUR');
        \Yiggle\Hive\Tests\Support\Submission\SubmissionStatuses::put($submission, $status);
        new \ReflectionProperty(Submission::class, 'createdAt')->setValue($submission, new \DateTimeImmutable($created));
        $this->em->persist($submission);

        return $submission;
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        return array_column($this->json()['counts'], 'count', 'key');
    }

    /**
     * @return list<string>
     */
    private function ids(): array
    {
        return array_column($this->json()['_embedded']['hive_submissions'], 'id');
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        /** @var array<string, mixed> $data */
        return $data;
    }
}
