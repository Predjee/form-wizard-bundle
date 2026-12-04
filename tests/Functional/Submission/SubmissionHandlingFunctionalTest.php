<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLine;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLineKind;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxDecision;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxScheme;
use Yiggle\FormWizardBundle\Mail\Domain\Model\SentMail;
use Yiggle\FormWizardBundle\Submission\Domain\Model\BaseWizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * FW-501: list filters, detail with timeline, handled/internal note and delete; FW-996b: detail sections.
 */
final class SubmissionHandlingFunctionalTest extends FunctionalTestCase
{
    public function testListFiltersByStatusPeriodAndHandled(): void
    {
        $this->createSubmissions();

        self::assertSame(['paid-old', 'paid-new'], $this->listedIds([
            'filter' => [
                'status' => 'completed',
            ],
        ]));
        self::assertSame(['paid-old'], $this->listedIds([
            'filter' => [
                'createdAt' => [
                    'from' => '2026-01-01',
                    'to' => '2026-01-15',
                ],
            ],
        ]));
        self::assertSame(['paid-old'], $this->listedIds([
            'filter' => [
                'handled' => 'true',
            ],
        ]));
        self::assertSame(['paid-new', 'open'], $this->listedIds([
            'filter' => [
                'handled' => 'false',
            ],
        ]));
        self::assertSame(['open'], $this->listedIds([
            'search' => 'open',
        ]));
    }

    public function testListRowShowsHandledFlag(): void
    {
        $this->createSubmissions();

        $rows = array_column($this->request('GET', '/admin/api/fw/forms/handling/submissions')['_embedded']['fw_submissions'], null, 'id');

        self::assertSame('€ 12,50', $rows['paid-old']['total']);
        self::assertTrue($rows['paid-old']['handled']);
        self::assertFalse($rows['paid-new']['handled']);
    }

    public function testDetailShowsAnswersByLabelAndTimeline(): void
    {
        $this->createSubmissions();

        $data = $this->request('GET', '/admin/api/fw/submissions/paid-new');

        $sections = array_column($data['sections'], null, 'type');

        self::assertSame('paid-new', $data['reference']);
        self::assertSame([[
            'label' => 'E-mail',
            'value' => 'paid-new@example.test',
        ]], $sections['answers']['steps'][0]['answers']);
        self::assertSame(
            ['Submitted', 'Payment started', 'Paid', 'Completed', 'Confirmation sent'],
            array_column($sections['history']['events'], 'label'),
        );
        self::assertSame([], $sections['answers']['actions']);
        self::assertSame('paid-new', $data['row']['id']);
        self::assertFalse($data['row']['handled']);
    }

    public function testDetailShowsThePaymentFromTheStoredOrderLinesAfterThePriceChanged(): void
    {
        $this->createSubmissions();
        $submission = $this->find('paid-new');
        self::assertNotNull($submission);
        $tax = new TaxDecision(TaxCategory::Standard, 2100, 'NL', TaxScheme::Domestic);
        $this->em->persist(new Order($submission, 'EUR', [
            new OrderLine(0, OrderLineKind::Item, 'Ticket', 2, 625, true, 1033, 217, 1250, $tax),
        ], new \DateTimeImmutable('2026-02-10 10:01')));
        $this->em->persist(new FormPaymentSettings($submission->getForm(), new PaymentSettings(PaymentMode::Required, 'mollie', 'EUR', '99.00')));
        $this->em->flush();

        $money = array_column($this->request('GET', '/admin/api/fw/submissions/paid-new')['sections'], null, 'type')['money'];

        self::assertSame('completed', $money['status']);
        self::assertSame('Ticket', $money['lines'][0]['label']);
        self::assertSame(2, $money['lines'][0]['quantity']);
        self::assertSame('€6.25', $money['lines'][0]['unitPrice']);
        self::assertSame('€12.50', $money['lines'][0]['amount']);
        self::assertSame([[
            'label' => 'VAT 21%',
            'amount' => '€2.17',
        ]], $money['vat']);
        self::assertSame('€12.50', $money['total']);
        self::assertSame('Payment via Test', $money['method']);
    }

    public function testDetailHasNoPaymentWithoutAnOrder(): void
    {
        $this->createSubmissions();

        $types = array_column($this->request('GET', '/admin/api/fw/submissions/paid-old')['sections'], 'type');

        self::assertSame(['answers', 'history'], $types);
    }

    public function testUpdateMarksHandledOnceAndStoresTrimmedNote(): void
    {
        $this->createSubmissions();

        $data = $this->request('PUT', '/admin/api/fw/submissions/paid-new', [
            'handled' => true,
            'internalNote' => '  Called back  ',
        ]);
        self::assertTrue($data['handled']);
        self::assertSame('Called back', $data['internalNote']);
        $handledAt = $this->find('paid-new')?->getHandledAt();
        self::assertNotNull($handledAt);

        $this->request('PUT', '/admin/api/fw/submissions/paid-new', [
            'handled' => true,
            'internalNote' => 'Called back',
        ]);
        self::assertEquals($handledAt, $this->find('paid-new')?->getHandledAt());

        $data = $this->request('PUT', '/admin/api/fw/submissions/paid-new', [
            'handled' => false,
            'internalNote' => '   ',
        ]);
        self::assertFalse($data['handled']);
        self::assertNull($data['internalNote']);
        self::assertNull($this->find('paid-new')?->getHandledAt());
    }

    public function testDeleteRemovesSubmission(): void
    {
        $this->createSubmissions();

        $this->client->request('DELETE', '/admin/api/fw/submissions/open');

        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->find('open'));
    }

    public function testDeletingUnknownSubmissionIsNotFound(): void
    {
        $this->expectOutputRegex('/NotFoundHttpException/');
        $this->client->request('DELETE', '/admin/api/fw/submissions/unknown');

        self::assertResponseStatusCodeSame(404);
    }

    private function createSubmissions(): void
    {
        $this->client->disableReboot();
        $form = new WizardForm('handling');
        $form->setTitle('Walk');
        $step = new WizardStep('contact');
        $step->setTitle('Contact');
        $form->addStep($step);
        $field = new WizardField('email-field');
        $field->setName('email');
        $field->setLabel('E-mail');
        $field->setType('email');
        $step->addStepField(new WizardStepField($step, $field));
        $this->em->persist($field);
        $this->em->persist($form);

        $old = $this->submission($form, 'paid-old', SubmissionStatus::Completed, '2026-01-15 23:30');
        $old->setTotalAmountCents(1250);
        $old->setHandledAt(new \DateTimeImmutable('2026-01-16 09:00'));

        $new = $this->submission($form, 'paid-new', SubmissionStatus::Completed, '2026-02-10 10:00');
        $payment = new SubmissionPayment($new, 1250, 'EUR', 'test')->markStarted(new \DateTimeImmutable('2026-02-10 10:01'));
        $payment->transitionTo(PaymentStatus::Completed, new \DateTimeImmutable('2026-02-10 10:02'));
        $this->em->persist($payment);
        new \ReflectionProperty(BaseWizardSubmission::class, 'completedAt')->setValue($new, new \DateTimeImmutable('2026-02-10 10:02'));
        $notification = new SentMail($new, 'confirmation');
        new \ReflectionProperty(SentMail::class, 'sentAt')->setValue($notification, new \DateTimeImmutable('2026-02-10 10:03'));
        $this->em->persist($notification);

        $this->submission($form, 'open', SubmissionStatus::AwaitingPayment, '2026-03-01 10:00');

        $this->em->flush();
        $this->em->clear();
    }

    private function submission(WizardForm $form, string $uuid, SubmissionStatus $status, string $createdAt): WizardSubmission
    {
        $submission = new WizardSubmission($uuid);
        $submission->setForm($form);
        $submission->setStatus($status);
        $submission->setData([
            'contact' => [
                'email' => $uuid . '@example.test',
            ],
        ]);
        new \ReflectionProperty(BaseWizardSubmission::class, 'createdAt')->setValue($submission, new \DateTimeImmutable($createdAt));
        $this->em->persist($submission);

        return $submission;
    }

    private function find(string $uuid): ?WizardSubmission
    {
        $this->em->clear();

        return $this->em->find(WizardSubmission::class, $uuid);
    }

    /**
     * Ids oldest first, so assertions read chronologically.
     *
     * @param array<string, mixed> $query
     * @return list<string>
     */
    private function listedIds(array $query): array
    {
        $data = $this->request('GET', '/admin/api/fw/forms/handling/submissions?' . http_build_query($query));
        $ids = array_column($data['_embedded']['fw_submissions'], 'id');
        self::assertSame(\count($ids), $data['total']);

        return array_reverse($ids);
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $uri, ?array $payload = null): array
    {
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: $payload !== null ? json_encode($payload, \JSON_THROW_ON_ERROR) : null);

        $content = (string) $this->client->getResponse()->getContent();
        $data = json_decode($content, true);
        self::assertIsArray($data, $content);

        return $data;
    }
}
