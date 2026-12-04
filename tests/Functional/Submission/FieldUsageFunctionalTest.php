<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Order;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLine;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\OrderLineKind;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\Webhook;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * The builder warns before a field name or a price changes (FW-909, FW-983): the endpoint reports what depends on the
 * saved definition, and a rename never rewrites stored answers.
 */
final class FieldUsageFunctionalTest extends FunctionalTestCase
{
    private const string STEP = '0192e7a0-0000-7000-8000-00000000e001';

    private const string NAME_FIELD = '0192e7a0-0000-7000-8000-00000000e101';

    private const string NOTE_FIELD = '0192e7a0-0000-7000-8000-00000000e102';

    private const array ANSWERS = [
        self::STEP => [
            'name' => 'Ada',
            'note' => '',
        ],
    ];

    public function testItReportsSubmissionCountsPerFieldAndTheWebhooks(): void
    {
        $id = $this->create();
        $form = $this->em->getRepository(WizardForm::class)->find($id);
        self::assertInstanceOf(WizardForm::class, $form);
        $form->setWebhooks([new Webhook('hook', 'https://example.test/hook', WebhookEvent::cases(), 'secret')]);
        $this->submission($form, self::ANSWERS);
        $this->submission($form, [
            self::STEP => [
                'name' => 'Grace',
                'note' => 'Hello',
            ],
        ]);
        $this->em->flush();

        $this->client->request('GET', '/admin/api/fw/forms/' . $id . '/field-usage');

        self::assertResponseIsSuccessful();
        self::assertSame([
            'submissions' => 2,
            'webhooks' => 1,
            'orders' => 0,
            'fields' => [
                [
                    'id' => self::NAME_FIELD,
                    'step' => self::STEP,
                    'name' => 'name',
                    'submissions' => 2,
                ],
                [
                    'id' => self::NOTE_FIELD,
                    'step' => self::STEP,
                    'name' => 'note',
                    'submissions' => 1,
                ],
            ],
        ], json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testItCountsTheOrdersThatKeepTheirPrices(): void
    {
        $id = $this->create();
        $form = $this->em->getRepository(WizardForm::class)->find($id);
        self::assertInstanceOf(WizardForm::class, $form);
        $this->submission($form, self::ANSWERS);
        $this->em->persist(new Order($this->submission($form, self::ANSWERS), 'EUR', [
            new OrderLine(0, OrderLineKind::Item, 'Ticket', 1, 1500, true, 1500, 0, 1500),
        ], new \DateTimeImmutable()));
        $this->em->flush();

        $this->client->request('GET', '/admin/api/fw/forms/' . $id . '/field-usage');

        self::assertResponseIsSuccessful();
        $usage = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($usage);
        self::assertSame(2, $usage['submissions']);
        self::assertSame(1, $usage['orders']);
    }

    public function testAnUnknownFormIsNotFound(): void
    {
        $this->client->request('GET', '/admin/api/fw/forms/0192e7a0-0000-7000-8000-0000000000ff/field-usage');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testRenamingAFieldLeavesStoredAnswersUntouched(): void
    {
        $id = $this->create();
        $form = $this->em->getRepository(WizardForm::class)->find($id);
        self::assertInstanceOf(WizardForm::class, $form);
        $submission = $this->submission($form, self::ANSWERS);
        $this->em->flush();
        $submissionId = $submission->getUuid();

        $this->request('PUT', '/admin/api/fw/forms/' . $id, [
            'title' => 'Usage',
            'steps' => [$this->step('full_name')],
        ]);
        self::assertResponseIsSuccessful();

        $this->em->clear();
        $stored = $this->em->getRepository(WizardSubmission::class)->find($submissionId);
        self::assertInstanceOf(WizardSubmission::class, $stored);
        self::assertSame(self::ANSWERS, $stored->getData());
    }

    private function create(): string
    {
        $this->client->disableReboot();
        $this->request('POST', '/admin/api/fw/forms', [
            'title' => 'Usage',
            'steps' => [$this->step('name')],
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertIsString($data['id']);

        return $data['id'];
    }

    /**
     * @return array<string, mixed>
     */
    private function step(string $firstName): array
    {
        return [
            'id' => self::STEP,
            'type' => 'step',
            'title' => 'One',
            'fields' => [
                [
                    'id' => self::NAME_FIELD,
                    'type' => 'text',
                    'name' => $firstName,
                    'label' => 'Name',
                ],
                [
                    'id' => self::NOTE_FIELD,
                    'type' => 'text',
                    'name' => 'note',
                    'label' => 'Note',
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function submission(WizardForm $form, array $answers): WizardSubmission
    {
        $submission = new WizardSubmission();
        $submission->setForm($form);
        $submission->setData($answers);
        $this->em->persist($submission);

        return $submission;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function request(string $method, string $uri, array $payload): void
    {
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($payload, \JSON_THROW_ON_ERROR));
    }
}
