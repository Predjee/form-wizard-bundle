<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Form;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

final class AdminConditionFunctionalTest extends FunctionalTestCase
{
    private const string FIRST = '0192e7a0-0000-7000-8000-000000000001';

    private const string SECOND = '0192e7a0-0000-7000-8000-000000000002';

    public function testConditionsRoundTripThroughTheAdminApi(): void
    {
        $this->post($this->payload([
            'match' => 'all',
            'rules' => [[
                'field' => [
                    'step' => self::FIRST,
                    'name' => 'gate',
                ],
                'operator' => 'is_checked',
                'value' => null,
            ]],
        ]));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $created = $this->json();
        $this->client->request('GET', '/admin/api/fw/forms/' . $created['id']);
        $form = $this->json();

        self::assertNull($form['steps'][0]['fields'][0]['conditions']);
        self::assertSame('is_checked', $form['steps'][0]['fields'][1]['conditions']['rules'][0]['operator']);
        self::assertSame(self::FIRST, $form['steps'][1]['conditions']['rules'][0]['field']['step']);

        $stepField = $this->em->getRepository(WizardStepField::class)->findAll();
        foreach ($stepField as $link) {
            self::assertArrayNotHasKey('conditions', $link->getField()->getConfig());
        }
    }

    public function testRulesWithoutConditionsMeanAlwaysVisible(): void
    {
        $this->post($this->payload([
            'match' => 'all',
            'rules' => [],
        ]));

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $form = $this->em->getRepository(WizardForm::class)->findAll()[0];
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                self::assertNull($stepField->getConditions());
            }
        }
    }

    public function testIncompleteRuleIsRejectedWithAReadableMessage(): void
    {
        $this->post($this->payload([
            'match' => 'all',
            'rules' => [[
                'field' => null,
                'operator' => null,
                'value' => null,
            ]],
        ]));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Details', $this->json()['message']);
        self::assertSame($this->json()['message'], $this->json()['detail']);
        self::assertSame(0, $this->em->getRepository(WizardForm::class)->count([]));
    }

    public function testRejectionsNameTheStepFieldAndRowTheyBelongTo(): void
    {
        $payload = $this->payload([
            'match' => 'all',
            'rules' => [[
                'field' => null,
                'operator' => null,
                'value' => null,
            ]],
        ]);
        $payload['steps'][0]['fields'][1]['id'] = '0192e7a0-0000-7000-8000-0000000000f1';
        $this->post($payload);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame([
            'step' => self::FIRST,
            'field' => '0192e7a0-0000-7000-8000-0000000000f1',
            'row' => null,
        ], $this->json()['location']);

        $payload = $this->payload(null);
        $payload['steps'][1]['fields'][] = [
            'id' => '0192e7a0-0000-7000-8000-0000000000f2',
            'type' => 'wizard_repeatable_group',
            'name' => 'people',
            'label' => 'People',
            'rowFields' => [[
                'type' => 'text',
                'name' => 'age',
                'label' => 'Age',
            ], [
                'type' => 'text',
                'name' => 'age',
                'label' => 'Age again',
            ]],
        ];
        $this->post($payload);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame([
            'step' => self::SECOND,
            'field' => '0192e7a0-0000-7000-8000-0000000000f2',
            'row' => 1,
        ], $this->json()['location']);
    }

    public function testStepIdOfAnotherWizardCannotBeReused(): void
    {
        $this->post($this->payload(null));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->post($this->payload(null));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testMailReceiversAndTextBlocksKeepTheirRules(): void
    {
        $rule = [
            'match' => 'all',
            'rules' => [[
                'field' => [
                    'step' => self::FIRST,
                    'name' => 'gate',
                ],
                'operator' => 'is_checked',
                'value' => null,
            ]],
        ];
        $payload = $this->payload(null);
        $payload['receivers'] = [
            [
                'type' => 'receiver',
                'receiverType' => 'to',
                'email' => 'office@example.test',
                'conditions' => [
                    'match' => 'all',
                    'rules' => [],
                ],
            ],
            [
                'type' => 'receiver',
                'receiverType' => 'cc',
                'email' => 'team@example.test',
                'conditions' => $rule,
            ],
        ];
        $payload['customerTextBlocks'] = [
            [
                'type' => 'text_block',
                'text' => '<p>Gate is open</p>',
                'conditions' => $rule,
            ],
            [
                'type' => 'text_block',
                'text' => '<p></p>',
            ],
        ];

        $this->post($payload);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->request('GET', '/admin/api/fw/forms/' . $this->json()['id']);
        $form = $this->json();

        self::assertNull($form['receivers'][0]['conditions']);
        self::assertSame('is_checked', $form['receivers'][1]['conditions']['rules'][0]['operator']);
        self::assertCount(1, $form['customerTextBlocks']);
        self::assertSame('<p>Gate is open</p>', $form['customerTextBlocks'][0]['text']);
        self::assertSame(self::FIRST, $form['customerTextBlocks'][0]['conditions']['rules'][0]['field']['step']);
    }

    public function testPaymentMailSettingsRoundTrip(): void
    {
        $payload = $this->payload(null);
        $payload['failedMailEnabled'] = true;
        $payload['failedMailSubject'] = 'Payment failed';
        $payload['failedMailText'] = '<p></p>';
        $payload['reminderMailEnabled'] = true;
        $payload['reminderMailAfterHours'] = 48;

        $this->post($payload);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->request('GET', '/admin/api/fw/forms/' . $this->json()['id']);
        $form = $this->json();

        self::assertTrue($form['failedMailEnabled']);
        self::assertSame('Payment failed', $form['failedMailSubject']);
        self::assertNull($form['failedMailText']);
        self::assertTrue($form['reminderMailEnabled']);
        self::assertSame(48, $form['reminderMailAfterHours']);
        self::assertNull($form['reminderMailSubject']);
    }

    public function testMailBrandingRoundTrip(): void
    {
        $payload = $this->payload(null);
        $payload['mailBrandColor'] = '#FF6600';
        $payload['mailLogo'] = [
            'id' => 12,
        ];
        $payload['mailFooterText'] = 'Walking club';
        $payload['mailTemplate'] = 'not-registered';

        $this->post($payload);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->request('GET', '/admin/api/fw/forms/' . $this->json()['id']);
        $form = $this->json();

        self::assertSame('#ff6600', $form['mailBrandColor']);
        self::assertSame([
            'id' => 12,
        ], $form['mailLogo']);
        self::assertSame('Walking club', $form['mailFooterText']);
        self::assertNull($form['mailTemplate']);
    }

    public function testReminderDelayMustBeReasonable(): void
    {
        $payload = $this->payload(null);
        $payload['reminderMailAfterHours'] = 0;

        $this->post($payload);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('between 1 and 720', (string) $this->client->getResponse()->getContent());
    }

    public function testIncompleteTextBlockRuleIsRejected(): void
    {
        $payload = $this->payload(null);
        $payload['customerTextBlocks'] = [[
            'type' => 'text_block',
            'text' => '<p>Hi</p>',
            'conditions' => [
                'match' => 'all',
                'rules' => [[
                    'field' => null,
                    'operator' => 'is',
                    'value' => null,
                ]],
            ],
        ]];

        $this->post($payload);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testRowFieldAndOptionRulesAreValidatedAndStored(): void
    {
        $payload = $this->payload(null);
        $payload['steps'][0]['fields'][] = [
            'type' => 'wizard_repeatable_group',
            'name' => 'participants',
            'label' => 'Participants',
            'rowFields' => [
                [
                    'type' => 'choice_with_price',
                    'name' => 'school',
                    'options' => [[
                        'type' => 'option',
                        'label' => 'A',
                        'value' => 'a',
                        'conditions' => [
                            'match' => 'all',
                            'rules' => [],
                        ],
                    ]],
                ],
                [
                    'type' => 'choice_with_price',
                    'name' => 'class',
                    'conditions' => [
                        'match' => 'all',
                        'rules' => [[
                            'field' => [
                                'step' => '@row',
                                'name' => 'school',
                            ],
                            'operator' => 'is_filled',
                            'value' => null,
                        ]],
                    ],
                ],
            ],
        ];

        $this->post($payload);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->client->request('GET', '/admin/api/fw/forms/' . $this->json()['id']);
        $rowFields = $this->json()['steps'][0]['fields'][2]['rowFields'];

        self::assertArrayNotHasKey('conditions', $rowFields[0]['options'][0]);
        self::assertSame('@row', $rowFields[1]['conditions']['rules'][0]['field']['step']);

        $payload['steps'][0]['id'] = '0192e7a0-0000-7000-8000-000000000003';
        $payload['steps'][1]['id'] = '0192e7a0-0000-7000-8000-000000000004';
        $payload['steps'][0]['fields'][2]['rowFields'][1]['conditions']['rules'][0]['operator'] = 'is';
        $this->post($payload);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Participants / class', $this->json()['message']);
    }

    /**
     * @param array<string, mixed>|null $conditions
     * @return array<string, mixed>
     */
    private function payload(?array $conditions): array
    {
        return [
            'title' => 'Conditional',
            'steps' => [
                [
                    'id' => self::FIRST,
                    'type' => 'step',
                    'title' => 'One',
                    'fields' => [
                        [
                            'type' => 'checkbox',
                            'name' => 'gate',
                            'label' => 'Gate',
                        ],
                        [
                            'type' => 'text',
                            'name' => 'details',
                            'label' => 'Details',
                            'conditions' => $conditions,
                        ],
                    ],
                ],
                [
                    'id' => self::SECOND,
                    'type' => 'step',
                    'title' => 'Two',
                    'conditions' => [
                        'match' => 'any',
                        'rules' => [[
                            'field' => [
                                'step' => self::FIRST,
                                'name' => 'gate',
                            ],
                            'operator' => 'is_filled',
                            'value' => null,
                        ]],
                    ],
                    'fields' => [],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function post(array $payload): void
    {
        $this->client->disableReboot();
        $this->client->request('POST', '/admin/api/fw/forms', server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($payload, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
