<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class RowConditionFunctionalTest extends FunctionalTestCase
{
    public function testRowFieldsAndOptionsCarryTheirRules(): void
    {
        $this->participantsWizard();

        $crawler = $this->client->request('GET', '/_hive/form/participants');

        $class = $crawler->filter('[data-hive-condition-row][data-hive-condition-name="class"]')->first();
        self::assertNotNull($class->attr('hidden'));
        self::assertStringContainsString('"step":"@row"', (string) $class->attr('data-hive-condition'));
        self::assertCount(2, $class->filter('[data-hive-option-condition]'));
    }

    public function testClassOfAnotherSchoolIsRejected(): void
    {
        $this->participantsWizard();

        $this->submit([
            'school' => 'a',
            'class' => 'b1',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('not available', (string) $this->client->getResponse()->getContent());
        self::assertSame(0, $this->em->getRepository(Submission::class)->count([]));
    }

    public function testMatchingClassIsStored(): void
    {
        $this->participantsWizard();

        $this->submit([
            'school' => 'b',
            'class' => 'b1',
        ]);

        self::assertResponseRedirects();
        self::assertSame([[
            'school' => 'b',
            'class' => 'b1',
        ]], array_values($this->submission()['participants']));
    }

    public function testClassIsIgnoredWithoutSchool(): void
    {
        $this->participantsWizard();

        $this->submit([
            'class' => 'a1',
        ]);

        self::assertResponseRedirects();
        self::assertArrayNotHasKey('class', array_values($this->submission()['participants'])[0]);
    }

    /**
     * @param array<string, string> $row
     */
    private function submit(array $row): void
    {
        $crawler = $this->client->request('GET', '/_hive/form/participants');
        $values = $crawler->filter('button[name$="[finish]"]')->form()->getPhpValues();
        $values['hive_flow']['step']['participants'] = [$row];
        $values['hive_flow']['navigator']['finish'] = '';

        $this->client->request('POST', '/_hive/form/participants', $values);
    }

    /**
     * @return array<string, mixed>
     */
    private function submission(): array
    {
        $submissions = $this->em->getRepository(Submission::class)->findAll();
        self::assertCount(1, $submissions);

        return $submissions[0]->getData()['step'];
    }

    private function participantsWizard(): void
    {
        $this->client->disableReboot();
        $hiveForm = new Form('participants');
        $hiveForm->rename('Participants');
        $step = new Step('step');
        $step->retitle('Step');
        $hiveForm->addStep($step);

        $field = new Field('participants-field');
        $field->rename('participants');
        $field->relabel('Participants');
        $field->changeType('repeatable_group');
        $field->configure([
            'rowFields' => [
                [
                    'type' => 'choice_with_price',
                    'name' => 'school',
                    'label' => 'School',
                    'options' => [[
                        'label' => 'School A',
                        'value' => 'a',
                    ], [
                        'label' => 'School B',
                        'value' => 'b',
                    ]],
                ],
                [
                    'type' => 'choice_with_price',
                    'name' => 'class',
                    'label' => 'Class',
                    'conditions' => $this->rule('is_filled'),
                    'options' => [
                        [
                            'label' => 'A1',
                            'value' => 'a1',
                            'conditions' => $this->rule('is', 'a'),
                        ],
                        [
                            'label' => 'B1',
                            'value' => 'b1',
                            'conditions' => $this->rule('is', 'b'),
                        ],
                    ],
                ],
            ],
        ]);
        $step->addStepField(new StepField($step, $field));
        $this->em->persist($field);
        $this->em->persist($hiveForm);
        $this->em->flush();
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(string $operator, ?string $value = null): array
    {
        return [
            'match' => 'all',
            'rules' => [[
                'field' => [
                    'step' => '@row',
                    'name' => 'school',
                ],
                'operator' => $operator,
                'value' => $value,
            ]],
        ];
    }
}
