<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\BaseWizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

final class InboxListFunctionalTest extends FunctionalTestCase
{
    public function testTheListCountsEveryChip(): void
    {
        $this->createSubmissions();

        $this->client->request('GET', '/admin/api/fw/forms/inbox/submissions');

        self::assertResponseIsSuccessful();
        self::assertSame([
            'all' => 4,
            'to_do' => 3,
            'awaiting_payment' => 1,
            'refunded' => 1,
        ], $this->counts());
        self::assertSame(['Everything', 'To do', 'Awaiting payment', 'Refunded'], array_column($this->json()['counts'], 'label'));
        self::assertFalse($this->json()['form']['published']);
    }

    public function testAChipFiltersTheRows(): void
    {
        $this->createSubmissions();

        $this->client->request('GET', '/admin/api/fw/forms/inbox/submissions?chip=refunded');
        self::assertSame(['refunded'], $this->ids());

        $this->client->request('GET', '/admin/api/fw/forms/inbox/submissions?chip=awaiting_payment');
        self::assertSame(['open'], $this->ids());

        $this->client->request('GET', '/admin/api/fw/forms/inbox/submissions?chip=to_do');
        self::assertSame(['open', 'refunded', 'new'], $this->ids());
    }

    public function testCountsFollowTheSearch(): void
    {
        $this->createSubmissions();

        $this->client->request('GET', '/admin/api/fw/forms/inbox/submissions?search=refunded%40example');

        self::assertSame(['refunded'], $this->ids());
        self::assertSame([
            'all' => 1,
            'to_do' => 1,
            'awaiting_payment' => 0,
            'refunded' => 1,
        ], $this->counts());
    }

    public function testAnUnknownChipShowsEverything(): void
    {
        $this->createSubmissions();

        $this->client->request('GET', '/admin/api/fw/forms/inbox/submissions?chip=gone');

        self::assertCount(4, $this->ids());
    }

    public function testRowsCarryTheAmountInCents(): void
    {
        $this->createSubmissions();

        $this->client->request('GET', '/admin/api/fw/forms/inbox/submissions?chip=awaiting_payment');
        $row = $this->json()['_embedded']['fw_submissions'][0];

        self::assertSame(3500, $row['amount']);
        self::assertSame('EUR', $row['currency']);
        self::assertSame('awaiting_payment', $row['submissionStatus']);
    }

    private function createSubmissions(): void
    {
        $this->client->disableReboot();

        $form = new WizardForm('inbox');
        $form->setTitle('Inbox');
        $form->setPublished(false);
        $this->em->persist($form);

        $handled = $this->submission($form, 'handled', SubmissionStatus::Completed, '-4 hours');
        $handled->setHandledAt(new \DateTimeImmutable('-1 hour'));
        $this->submission($form, 'new', SubmissionStatus::Completed, '-3 hours');
        $refunded = $this->submission($form, 'refunded', SubmissionStatus::Completed, '-2 hours');
        $this->submission($form, 'open', SubmissionStatus::AwaitingPayment, '-1 hour');

        $payment = new SubmissionPayment($refunded, 3500, 'EUR', 'fake');
        $payment->transitionTo(PaymentStatus::Completed);
        $payment->transitionTo(PaymentStatus::Refunded);
        $this->em->persist($payment);

        $this->em->flush();
    }

    private function submission(WizardForm $form, string $uuid, SubmissionStatus $status, string $created): WizardSubmission
    {
        $submission = new WizardSubmission($uuid);
        $submission->setForm($form);
        $submission->setData([
            'contact' => [
                'email' => $uuid . '@example.test',
            ],
        ]);
        $submission->setStatus($status);
        $submission->setTotalAmountCents(3500);
        new \ReflectionProperty(BaseWizardSubmission::class, 'createdAt')->setValue($submission, new \DateTimeImmutable($created));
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
        return array_column($this->json()['_embedded']['fw_submissions'], 'id');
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
