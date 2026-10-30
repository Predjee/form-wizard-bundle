<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStepField;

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
        self::assertSame(0, $this->em->getRepository(WizardForm::class)->count([]));
    }

    public function testStepIdOfAnotherWizardCannotBeReused(): void
    {
        $this->post($this->payload(null));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->post($this->payload(null));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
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
